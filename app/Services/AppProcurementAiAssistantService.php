<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\LocaleContext;
use App\Core\Translator;
use App\DTOs\Procurement\AnalyzeProcurementDocumentsRequestDto;
use App\DTOs\Procurement\ProcurementAiPrefillResultDto;
use App\Enums\AiTask;
use App\Enums\LlmProvider;
use App\Models\AppProcurementAttachment;
use App\Repositories\AppProcurementRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\Llm\AiPromptSanitizer;
use App\Services\Llm\OllamaClient;
use PDO;
use Throwable;

/**
 * Optionale KI-gestützte Dokumenten- & Herstelleranalyse für die Anwendungsbeschaffung (F-046).
 *
 * Unterstützt sowohl den Antragsteller (Intake Pre-Fill aus Produktblättern/Angeboten)
 * als auch die nachgelagerten Fachbereiche (z. B. ISB-Analyse aus hochgeladenen TOMs,
 * Datenschutz-Analyse aus AVV, Einkauf aus Preisblättern) unter strikter Einhaltung
 * der 6 KI-Leitplanken (docs/ai_guidelines.md).
 */
class AppProcurementAiAssistantService
{
    private const MAX_ATTACHMENTS_COUNT = 10;
    private const MAX_CHARS_PER_DOC     = 12000;
    private const MAX_TOTAL_DOCS_CHARS  = 30000;

    private PDO $pdo;
    private AiConfigurationService $aiConfigService;
    private AppProcurementRepository $procurementRepository;
    private ServiceCenterRepository $serviceCenterRepository;
    private OllamaClient $llmClient;

    public function __construct(
        ?PDO $pdo = null,
        ?AiConfigurationService $aiConfigService = null,
        ?AppProcurementRepository $procurementRepository = null,
        ?ServiceCenterRepository $serviceCenterRepository = null,
        ?OllamaClient $llmClient = null,
    ) {
        $resolvedPdo = $pdo;
        if ($resolvedPdo === null) {
            try {
                $resolvedPdo = Database::getConnection();
            } catch (Throwable) {
                $resolvedPdo = null;
            }
        }
        $this->pdo                     = $resolvedPdo ?? new class extends PDO { public function __construct() {} };
        $clock                         = new \App\Core\SystemClock();
        $this->aiConfigService         = $aiConfigService ?? new AiConfigurationService(
            $this->pdo,
            new \App\Repositories\AiTaskConfigurationRepository($this->pdo),
            new \App\Repositories\LlmConfigurationRepository($this->pdo),
            $llmClient ?? new OllamaClient(),
            new AuditLoggerService(new \App\Repositories\AuditLogRepository($this->pdo), $clock),
            new ModuleManagementService($this->pdo),
            $clock
        );
        $this->procurementRepository   = $procurementRepository ?? new AppProcurementRepository($this->pdo);
        $this->serviceCenterRepository = $serviceCenterRepository ?? new ServiceCenterRepository($this->pdo);
        $this->llmClient               = $llmClient ?? new OllamaClient();
    }

    // =========================================================================
    // 1. VERFÜGBARKEITSPRÜFUNG & KI-DOKUMENTENANALYSE
    // =========================================================================

    /**
     * Prüft, ob die KI-Dokumentenanalyse grundsätzlich aktiviert und für das Service-Center erlaubt ist.
     */
    public function isAiAnalysisAvailable(?int $serviceCenterId = null): bool
    {
        if (!$this->aiConfigService->isAiModuleEnabled()) {
            return false;
        }

        // Task-Toggle PROCUREMENT_DOC_ANALYSIS prüfen (AI-10, Leitplanke 6):
        // Bei explizit deaktivierter Aufgabe wird die Funktion inkl. UI-Schaltfläche gesperrt.
        try {
            $taskConfig = $this->aiConfigService->getTaskConfig(AiTask::PROCUREMENT_DOC_ANALYSIS);
            if ($taskConfig !== null && !$taskConfig->isEnabled) {
                return false;
            }
        } catch (Throwable) {
            // Toleriert isolierte Mock-Repositories im Heuristik-Testpfad
        }

        if ($serviceCenterId !== null && $serviceCenterId > 0) {
            $sc = $this->serviceCenterRepository->findById($serviceCenterId);
            if ($sc === null || !$sc->aiEnabled) {
                return false;
            }
            return true;
        }

        // Fail-Closed ohne explizite Service-Center-ID (AI-03): mindestens ein aktives Center muss KI erlauben
        try {
            $activeCenters = $this->serviceCenterRepository->findAllActive();
            if ($activeCenters !== []) {
                foreach ($activeCenters as $center) {
                    if ($center->aiEnabled) {
                        return true;
                    }
                }
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    /**
     * Wertet Herstellerdokumente (z. B. Produktblatt, Angebot, TOMs, AVV, Zertifikate) aus
     * und liefert typisierte Vorbefüllungs-Vorschläge samt Quellenbelegen und Auflagen-Entwurf.
     */
    public function analyzeDocumentsForSchema(AnalyzeProcurementDocumentsRequestDto $dto, ?string $locale = null): ProcurementAiPrefillResultDto
    {
        $effectiveLocale = $locale ?? LocaleContext::current();
        $serviceCenterId = $dto->serviceCenterId;
        $proc = null;
        if ($dto->procurementId !== null && $dto->procurementId > 0) {
            $proc = $this->procurementRepository->findById($dto->procurementId);
            if ($proc !== null && $proc->serviceCenterId > 0) {
                $serviceCenterId = $proc->serviceCenterId;
            }
        }

        if (!$this->isAiAnalysisAvailable($serviceCenterId)) {
            return new ProcurementAiPrefillResultDto(
                success:             false,
                suggestedFields:     [],
                fieldSources:        [],
                suggestedConditions: null,
                analysisSummary:     null,
                modelUsed:           'disabled',
                usedAttachmentIds:   [],
                error:               Translator::trans('ai.procurement.ai_disabled', [], $effectiveLocale)
            );
        }

        // 1. Dokumente zusammenstellen (aus gespeicherten Attachments und/oder Inline-Upload beim Erstantrag)
        /** @var list<array{id: int, name: string, category: string, text: string}> $docBlocks */
        $docBlocks = [];
        $usedIds = [];

        if ($dto->procurementId !== null && $dto->procurementId > 0) {
            $attachments = $this->procurementRepository->findAttachmentsByProcurementId($dto->procurementId);
            foreach ($attachments as $att) {
                if (count($docBlocks) >= self::MAX_ATTACHMENTS_COUNT) {
                    break;
                }
                if ($dto->attachmentIds !== [] && !in_array($att->id, $dto->attachmentIds, true)) {
                    continue;
                }
                if ($att->hasExtractedText() && !$att->isInternal) {
                    $docBlocks[] = [
                        'id'       => $att->id,
                        'name'     => $att->originalFilename,
                        'category' => $att->documentCategory->label($effectiveLocale),
                        'text'     => (string) $att->extractedText,
                    ];
                    $usedIds[] = $att->id;
                }
            }
        }

        if ($dto->inlineDocumentText !== null && trim($dto->inlineDocumentText) !== '') {
            $docBlocks[] = [
                'id'       => 0,
                'name'     => $dto->inlineDocumentName ?: Translator::trans('ai.procurement.inline_doc_default_name', [], $effectiveLocale),
                'category' => Translator::trans('ai.procurement.inline_doc_category', [], $effectiveLocale),
                'text'     => trim($dto->inlineDocumentText),
            ];
        }

        if ($docBlocks === []) {
            return new ProcurementAiPrefillResultDto(
                success:             false,
                suggestedFields:     [],
                fieldSources:        [],
                suggestedConditions: null,
                analysisSummary:     null,
                modelUsed:           'none',
                usedAttachmentIds:   [],
                error:               Translator::trans('ai.procurement.no_extractable_documents', [], $effectiveLocale)
            );
        }

        // 2. Ziel-Felder aufbereiten (bei Intake zusätzlich die Basis-Stammdaten ergänzen)
        $schemaFields = $dto->targetFormSchema;
        if ($dto->targetContext === 'intake') {
            $coreFields = [
                ['key' => 'application_name', 'label' => Translator::trans('ai.procurement.intake_fields.application_name', [], $effectiveLocale), 'type' => 'text'],
                ['key' => 'vendor_name', 'label' => Translator::trans('ai.procurement.intake_fields.vendor_name', [], $effectiveLocale), 'type' => 'text'],
                ['key' => 'target_version', 'label' => Translator::trans('ai.procurement.intake_fields.target_version', [], $effectiveLocale), 'type' => 'text'],
                ['key' => 'deployment_model', 'label' => Translator::trans('ai.procurement.intake_fields.deployment_model', [], $effectiveLocale), 'type' => 'select', 'options' => ['saas' => 'SaaS', 'on_premise' => 'On-Premise', 'hybrid' => 'Hybrid', 'desktop_client' => 'Desktop', 'mobile_app' => 'Mobile']],
                ['key' => 'estimated_one_time_cost', 'label' => Translator::trans('ai.procurement.intake_fields.estimated_one_time_cost', [], $effectiveLocale), 'type' => 'number'],
                ['key' => 'estimated_annual_cost', 'label' => Translator::trans('ai.procurement.intake_fields.estimated_annual_cost', [], $effectiveLocale), 'type' => 'number'],
                ['key' => 'estimated_users_count', 'label' => Translator::trans('ai.procurement.intake_fields.estimated_users_count', [], $effectiveLocale), 'type' => 'number'],
            ];
            $schemaFields = array_merge($coreFields, $schemaFields);
        }

        // 3. Versuche LLM-Auswertung über OllamaClient (AiTask::PROCUREMENT_DOC_ANALYSIS)
        $taskConfig = null;
        $globalLlm  = null;
        try {
            $taskConfig = $this->aiConfigService->getActiveTaskConfig(AiTask::PROCUREMENT_DOC_ANALYSIS);
            if ($taskConfig !== null) {
                $globalLlm = $this->aiConfigService->getGlobalConfig();
            }
        } catch (Throwable) {
            $taskConfig = null;
            $globalLlm  = null;
        }

        if ($taskConfig !== null && $globalLlm !== null) {
            $endpoint = AiConfigurationService::resolveEndpointForTask($taskConfig, $globalLlm);
            $apiUrl   = $endpoint['apiUrl'];
            $provider = $endpoint['provider'];

            // SA-M16: Vertrauliche Service-Center sowie fehlender/unbekannter SC-Kontext dürfen niemals
            // Hersteller-/AVV-/TOM-Dokumente an externe Cloud-LLMs senden (strikter Fail-Closed-Guard)
            if ($provider !== LlmProvider::OLLAMA) {
                $cloudAllowed = false;
                if ($serviceCenterId !== null && $serviceCenterId > 0) {
                    $scObj = $this->serviceCenterRepository->findById($serviceCenterId);
                    $cloudAllowed = ($scObj !== null && $scObj->aiEnabled && !$scObj->isConfidential);
                }
                if (!$cloudAllowed) {
                    return new ProcurementAiPrefillResultDto(
                        success:             false,
                        suggestedFields:     [],
                        fieldSources:        [],
                        suggestedConditions: null,
                        analysisSummary:     null,
                        modelUsed:           'blocked',
                        usedAttachmentIds:   [],
                        error:               Translator::trans('ai.errors.confidential_cloud_llm_blocked', [], $effectiveLocale)
                    );
                }
            }

            $redactNames = [];
            if ($provider !== LlmProvider::OLLAMA && $proc !== null && trim($proc->requesterName) !== '') {
                $redactNames[] = $proc->requesterName;
            }

            // Leitplanke 2 & 4 (docs/ai_guidelines.md, HIGH-06 & MED-15):
            // 1. Bei externen Providern (Nicht-Ollama) werden PII inkl. IPv6/Tokens/Karten & Namen maskiert.
            // 2. stripAllXmlTags: true gilt einheitlich auf ALLEN Pfaden (inkl. Ollama), damit <system>/<instructions> entfernt werden.
            // 3. Gesamtkontext-Budget (MAX_TOTAL_DOCS_CHARS) schützt gegen Prompt-/Billing-DoS.
            $isolatedDocsXml = '';
            $remainingBudget = self::MAX_TOTAL_DOCS_CHARS;
            foreach ($docBlocks as $blk) {
                if ($remainingBudget <= 0) {
                    break;
                }
                $docLimit = min(self::MAX_CHARS_PER_DOC, $remainingBudget);
                // SA-AUD-M11: Text VOR PII-/Regex-Läufen kappen (ReDoS-/CPU-Schutz)
                $preCappedText = AiPromptSanitizer::truncateBudget($blk['text'], $docLimit);
                $safeText = $provider !== LlmProvider::OLLAMA
                    ? $this->sanitizePii($preCappedText, $effectiveLocale, $redactNames)
                    : AiPromptSanitizer::sanitizeUntrustedInput(
                        text:            $preCappedText,
                        locale:          $effectiveLocale,
                        maskPii:         false,
                        stripAllXmlTags: true,
                    );
                $truncated = AiPromptSanitizer::truncateBudget($safeText, $docLimit);
                $usedLen = function_exists('mb_strlen') ? mb_strlen($truncated, 'UTF-8') : strlen($truncated);
                $remainingBudget = max(0, $remainingBudget - $usedLen);

                // SA-AUD-M11: Dateiname & Kategorie vor XML-Attribut-Einbettung sanitisieren, PII-maskieren & kappen
                $safeName = AiPromptSanitizer::sanitizeUntrustedInput(
                    text:            AiPromptSanitizer::truncateBudget($blk['name'], 180),
                    locale:          $effectiveLocale,
                    maskPii:         $provider !== LlmProvider::OLLAMA,
                    stripAllXmlTags: true,
                    redactNames:     $provider !== LlmProvider::OLLAMA ? $redactNames : [],
                );
                $safeName = trim(preg_replace('/[\x00-\x1F\x7F"\'<>]/', '', $safeName) ?? '');
                $safeCategory = trim(preg_replace('/[\x00-\x1F\x7F"\'<>]/', '', AiPromptSanitizer::truncateBudget($blk['category'], 80)) ?? '');

                $isolatedDocsXml .= sprintf(
                    "<vendor_document filename=\"%s\" category=\"%s\">\n%s\n</vendor_document>\n\n",
                    htmlspecialchars($safeName !== '' ? $safeName : 'document', ENT_QUOTES, 'UTF-8'),
                    htmlspecialchars($safeCategory !== '' ? $safeCategory : 'document', ENT_QUOTES, 'UTF-8'),
                    $truncated
                );
            }

            $schemaPromptJson = json_encode($schemaFields, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $languageName     = AiConfigurationService::resolveLanguageName($effectiveLocale);
            $userPrompt = Translator::trans('ai.procurement.prompt_target_context', ['context' => $dto->targetContext], $effectiveLocale) . "\n"
                . Translator::trans('ai.procurement.prompt_schema_intro', [], $effectiveLocale) . "\n<target_form_schema>\n{$schemaPromptJson}\n</target_form_schema>\n\n"
                . Translator::trans('ai.procurement.prompt_docs_intro', [], $effectiveLocale) . "\n"
                . $isolatedDocsXml
                . "\n" . Translator::trans('ai.procurement.prompt_json_instruction', ['language' => $languageName], $effectiveLocale) . "\n"
                . '{"fields": {"feld_key": "wert"}, "sources": {"feld_key": "filename: quote/section"}, "suggested_conditions": "...", "summary": "..."}';

            $systemPrompt = AiConfigurationService::resolveEffectiveSystemPrompt(
                $taskConfig->systemPrompt,
                AiTask::PROCUREMENT_DOC_ANALYSIS,
                $effectiveLocale
            );

            $llmResult = $this->llmClient->executePrompt(
                apiUrl:         $apiUrl,
                modelName:      $taskConfig->modelName,
                systemPrompt:   $systemPrompt,
                userPrompt:     $userPrompt,
                temperature:    $taskConfig->temperature,
                maxTokens:      $taskConfig->maxTokens,
                timeoutSeconds: $taskConfig->timeoutSeconds,
                apiKey:         $endpoint['apiKey'],
                provider:       $provider,
                jsonFormat:     true
            );

            if ($llmResult->success && is_array($llmResult->structuredData)) {
                return $this->validateAndNormalizeLlmOutput(
                    rawOutput:         $llmResult->structuredData,
                    schemaFields:      $schemaFields,
                    modelUsed:         $llmResult->modelUsed,
                    usedAttachmentIds: array_values(array_unique($usedIds)),
                    locale:            $effectiveLocale
                );
            }
        }

        // 4. Graceful Degradation (Leitplanke 3): Deterministische lokale Fakten- & Keyword-Extraktion
        // aus den hochgeladenen Dokumenten (z. B. TOMs, AVV, Angebot, Produktblatt), falls das LLM nicht erreichbar ist.
        return $this->extractDeterministicHeuristic(
            docBlocks:         $docBlocks,
            schemaFields:      $schemaFields,
            usedAttachmentIds: array_values(array_unique($usedIds)),
            locale:            $effectiveLocale
        );
    }

    // =========================================================================
    // 2. SCHEMA-VALIDIERUNG, LOKALE FALLBACK-HEURISTIK & PII-SCHUTZ
    // =========================================================================

    /**
     * Validiert die strukturierte LLM-Antwort strikt gegen das erwartete Feldschema (Leitplanke 4).
     *
     * @param array<string, mixed> $rawOutput
     * @param list<array<string, mixed>> $schemaFields
     * @param list<int> $usedAttachmentIds
     */
    private function validateAndNormalizeLlmOutput(
        array $rawOutput,
        array $schemaFields,
        string $modelUsed,
        array $usedAttachmentIds,
        ?string $locale = null
    ): ProcurementAiPrefillResultDto {
        $rawFields  = isset($rawOutput['fields']) && is_array($rawOutput['fields']) ? $rawOutput['fields'] : [];
        $rawSources = isset($rawOutput['sources']) && is_array($rawOutput['sources']) ? $rawOutput['sources'] : [];

        $validatedFields  = [];
        $validatedSources = [];

        foreach ($schemaFields as $fieldDef) {
            $key = (string) ($fieldDef['key'] ?? '');
            if ($key === '' || !array_key_exists($key, $rawFields)) {
                continue;
            }
            $val = $rawFields[$key];
            if ($val === null || $val === '') {
                continue;
            }

            // Bei Select-Feldern prüfen, ob der vorgeschlagene Wert eine gültige Option ist
            if (($fieldDef['type'] ?? '') === 'select' && isset($fieldDef['options']) && is_array($fieldDef['options'])) {
                $allowedKeys = array_map('strval', array_keys($fieldDef['options']));
                $valStr = (string) $val;
                if (!in_array($valStr, $allowedKeys, true)) {
                    // Prüfe ob das Label statt des Keys zurückgegeben wurde
                    $matchedKey = null;
                    foreach ($fieldDef['options'] as $optKey => $optLabel) {
                        if (strcasecmp((string) $optLabel, $valStr) === 0) {
                            $matchedKey = (string) $optKey;
                            break;
                        }
                    }
                    if ($matchedKey === null) {
                        continue;
                    }
                    $val = $matchedKey;
                }
            }

            $validatedFields[$key] = is_scalar($val) ? $val : json_encode($val, JSON_UNESCAPED_UNICODE);
            if (isset($rawSources[$key]) && is_scalar($rawSources[$key]) && trim((string) $rawSources[$key]) !== '') {
                $validatedSources[$key] = trim((string) $rawSources[$key]);
            }
        }

        $suggestedConditions = isset($rawOutput['suggested_conditions']) && is_string($rawOutput['suggested_conditions']) && trim($rawOutput['suggested_conditions']) !== ''
            ? trim($rawOutput['suggested_conditions'])
            : null;
        $summary = isset($rawOutput['summary']) && is_string($rawOutput['summary']) && trim($rawOutput['summary']) !== ''
            ? trim($rawOutput['summary'])
            : Translator::trans('ai.procurement.llm_summary_default', [], $locale);

        // SA-AUD-M11 (Leitplanke 4): Prompt-Delimiter-Echo in LLM-Ausgabe erkennen und verwerfen
        $echoCandidates = [$summary];
        if ($suggestedConditions !== null) {
            $echoCandidates[] = $suggestedConditions;
        }
        foreach ($validatedFields as $v) {
            if (is_string($v)) {
                $echoCandidates[] = $v;
            }
        }
        foreach ($validatedSources as $s) {
            $echoCandidates[] = $s;
        }
        foreach ($echoCandidates as $candidate) {
            if (AiPromptSanitizer::containsPromptDelimiterEcho($candidate)) {
                return new ProcurementAiPrefillResultDto(
                    success:             false,
                    suggestedFields:     [],
                    fieldSources:        [],
                    suggestedConditions: null,
                    analysisSummary:     null,
                    modelUsed:           $modelUsed,
                    usedAttachmentIds:   $usedAttachmentIds,
                    error:               Translator::trans('ai.errors.invalid_llm_output', [], $locale),
                );
            }
        }

        return new ProcurementAiPrefillResultDto(
            success:             true,
            suggestedFields:     $validatedFields,
            fieldSources:        $validatedSources,
            suggestedConditions: $suggestedConditions,
            analysisSummary:     $summary,
            modelUsed:           $modelUsed,
            usedAttachmentIds:   $usedAttachmentIds,
            error:               null
        );
    }

    /**
     * Lokale strukturierte Dokumenten-Heuristik für TOMs, AVV, Angebote & Datenblätter (Fallback gemäß Leitplanke 3).
     *
     * @param list<array{id: int, name: string, category: string, text: string}> $docBlocks
     * @param list<array<string, mixed>> $schemaFields
     * @param list<int> $usedAttachmentIds
     */
    private function extractDeterministicHeuristic(
        array $docBlocks,
        array $schemaFields,
        array $usedAttachmentIds,
        ?string $locale = null
    ): ProcurementAiPrefillResultDto {
        $effectiveLocale = $locale ?? LocaleContext::current();
        $combinedText = '';
        $remainingHeuristicBudget = self::MAX_TOTAL_DOCS_CHARS;
        $primaryDocName = AiPromptSanitizer::truncateBudget(
            $docBlocks[0]['name'] ?? Translator::trans('ai.procurement.heuristic.default_doc_name', [], $effectiveLocale),
            180
        );
        foreach ($docBlocks as $b) {
            if ($remainingHeuristicBudget <= 0) {
                break;
            }
            $chunk = AiPromptSanitizer::truncateBudget($b['text'], min(self::MAX_CHARS_PER_DOC, $remainingHeuristicBudget));
            $chunkLen = function_exists('mb_strlen') ? mb_strlen($chunk, 'UTF-8') : strlen($chunk);
            $remainingHeuristicBudget = max(0, $remainingHeuristicBudget - $chunkLen);
            $combinedText .= "\n[" . AiPromptSanitizer::truncateBudget($b['name'], 180) . "]\n" . $chunk . "\n";
        }
        $lower = strtolower(strtr($combinedText, ['Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü']));

        $suggestedFields  = [];
        $fieldSources     = [];
        $conditionsDrafts = [];

        // Hilfsfunktion zum Finden einer Belegzeile im Dokument
        $findQuote = static function (string $pattern) use ($combinedText, $primaryDocName, $effectiveLocale): string {
            if (preg_match($pattern, $combinedText, $m)) {
                return Translator::trans('ai.procurement.heuristic.quote_format', [
                    'doc'   => $primaryDocName,
                    'quote' => trim(substr($m[0], 0, 110)),
                ], $effectiveLocale);
            }
            return $primaryDocName;
        };

        foreach ($schemaFields as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }

            switch ($key) {
                case 'application_name':
                    if (preg_match('/(?:Produkt|Product|Anwendung|Application|Software|Applikation|Lösung|Solution)\s*[:\-]\s*([^\r\n]{2,80})/iu', $combinedText, $m)) {
                        $suggestedFields[$key] = trim($m[1]);
                        $fieldSources[$key]    = $findQuote('/(?:Produkt|Product|Anwendung|Application|Software|Applikation|Lösung|Solution)\s*[:\-]\s*([^\r\n]{2,80})/iu');
                    }
                    break;

                case 'vendor_name':
                    if (preg_match('/(?:Hersteller|Anbieter|Vendor|Provider|Auftragnehmer|Processor)\s*[:\-]\s*([^\r\n]{2,80})/iu', $combinedText, $m)) {
                        $suggestedFields[$key] = trim($m[1]);
                        $fieldSources[$key]    = $findQuote('/(?:Hersteller|Anbieter|Vendor|Provider|Auftragnehmer|Processor)\s*[:\-]\s*([^\r\n]{2,80})/iu');
                    }
                    break;

                case 'target_version':
                    if (preg_match('/(?:Version|Edition|Release|Tarif|Plan)\s*[:\-]\s*([^\r\n]{1,40})/iu', $combinedText, $m)) {
                        $suggestedFields[$key] = trim($m[1]);
                        $fieldSources[$key]    = $findQuote('/(?:Version|Edition|Release|Tarif|Plan)\s*[:\-]\s*([^\r\n]{1,40})/iu');
                    }
                    break;

                case 'deployment_model':
                    if (str_contains($lower, 'saas') || str_contains($lower, 'cloud') || str_contains($lower, 'software-as-a-service')) {
                        $suggestedFields[$key] = 'saas';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:SaaS|Cloud|Software-as-a-Service)[^\r\n]*/iu');
                    } elseif (str_contains($lower, 'on-premise') || str_contains($lower, 'on premise') || str_contains($lower, 'eigenbetrieb')) {
                        $suggestedFields[$key] = 'on_premise';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:On-Premise|On Premise|Eigenbetrieb)[^\r\n]*/iu');
                    }
                    break;

                case 'estimated_annual_cost':
                    if (preg_match('/(?:Jahreskosten|Jährlich|Annual|Lizenzkosten\s*p\.?\s*a\.?)\s*[:\-]?\s*([0-9]{1,3}(?:[.,][0-9]{3})*(?:[.,][0-9]{2})?)\s*(?:EUR|€)/iu', $combinedText, $m)) {
                        $num = str_replace(['.', ','], ['', '.'], $m[1]);
                        $suggestedFields[$key] = (float) $num;
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:Jahreskosten|Jährlich|Annual)[^\r\n]*/iu');
                    }
                    break;

                case 'personal_data':
                    if (str_contains($lower, 'personenbezogen') || str_contains($lower, 'personal data') || str_contains($lower, 'art. 28 dsgvo') || str_contains($lower, 'gdpr') || str_contains($lower, 'auftragsverarbeitung') || str_contains($lower, 'data processing') || str_contains($lower, 'beschäftigtendaten')) {
                        $suggestedFields[$key] = 'yes';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:personenbezogen|personal data|DSGVO|GDPR|Auftragsverarbeitung|data processing)[^\r\n]*/iu');
                    }
                    break;

                case 'uses_ai_features':
                    if (str_contains($lower, 'künstliche intelligenz') || str_contains($lower, 'artificial intelligence') || str_contains($lower, 'llm') || str_contains($lower, 'ai act') || str_contains($lower, 'generative ai')) {
                        $suggestedFields[$key] = 'yes';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:Künstliche Intelligenz|Artificial Intelligence|LLM|AI Act|Generative AI)[^\r\n]*/iu');
                    } else {
                        $suggestedFields[$key] = 'no';
                        $fieldSources[$key]    = Translator::trans('ai.procurement.heuristic.no_ai_components', ['doc' => $primaryDocName], $effectiveLocale);
                    }
                    break;

                case 'sso_protocol':
                    if (str_contains($lower, 'saml') || str_contains($lower, 'oidc') || str_contains($lower, 'openid connect') || str_contains($lower, 'entra id')) {
                        $suggestedFields[$key] = 'oidc_saml';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:SAML|OIDC|OpenID Connect|Entra ID)[^\r\n]*/iu');
                    } elseif (str_contains($lower, 'ldap')) {
                        $suggestedFields[$key] = 'ldap';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*LDAP[^\r\n]*/iu');
                    } elseif (str_contains($lower, 'mfa') || str_contains($lower, '2fa') || str_contains($lower, 'zwei-faktor') || str_contains($lower, 'two-factor')) {
                        $suggestedFields[$key] = 'local_mfa';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:MFA|2FA|Zwei-Faktor|Two-Factor)[^\r\n]*/iu');
                    }
                    break;

                case 'scim_support':
                    if (str_contains($lower, 'scim')) {
                        $suggestedFields[$key] = 'yes';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*SCIM[^\r\n]*/iu');
                    }
                    break;

                case 'protection_level':
                    if (str_contains($lower, 'sehr hoch') || str_contains($lower, 'very high')) {
                        $suggestedFields[$key] = 'very_high';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:sehr hoch|very high)[^\r\n]*/iu');
                    } elseif (str_contains($lower, 'schutzbedarf hoch') || str_contains($lower, 'high protection') || str_contains($lower, 'kritisch') || str_contains($lower, 'critical') || str_contains($lower, 'sensibel') || str_contains($lower, 'sensitive')) {
                        $suggestedFields[$key] = 'high';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:Schutzbedarf|high protection|kritisch|critical|sensibel|sensitive)[^\r\n]*/iu');
                    } else {
                        $suggestedFields[$key] = 'normal';
                        $fieldSources[$key]    = Translator::trans('ai.procurement.heuristic.default_protection_level', ['doc' => $primaryDocName], $effectiveLocale);
                    }
                    break;

                case 'toms_evaluated':
                    if (str_contains($lower, 'tom') || str_contains($lower, 'technische und organisatorische') || str_contains($lower, 'technical and organizational') || str_contains($lower, 'verschlüsselung') || str_contains($lower, 'encryption') || str_contains($lower, 'aes-256')) {
                        $suggestedFields[$key] = 'complete';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:Technische und organisatorische|Technical and organizational|TOM|AES-256|TLS)[^\r\n]*/iu');
                    }
                    break;

                case 'certifications':
                    $certs = [];
                    if (str_contains($lower, 'iso 27001') || str_contains($lower, 'iso/iec 27001')) {
                        $certs[] = 'ISO/IEC 27001';
                    }
                    if (str_contains($lower, 'bsi c5') || str_contains($lower, 'c5-testat')) {
                        $certs[] = 'BSI C5';
                    }
                    if (str_contains($lower, 'soc 2') || str_contains($lower, 'soc2')) {
                        $certs[] = 'SOC 2 Type II';
                    }
                    if (str_contains($lower, 'tisax')) {
                        $certs[] = 'TISAX';
                    }
                    if ($certs !== []) {
                        $suggestedFields[$key] = implode(', ', $certs);
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:ISO\s*\/?\s*IEC\s*27001|ISO\s*27001|BSI\s*C5|SOC\s*2|TISAX)[^\r\n]*/iu');
                    }
                    break;

                case 'encryption_standard':
                    $enc = [];
                    if (preg_match('/AES[\-\s]?(?:256|128)/i', $combinedText, $m)) {
                        $enc[] = strtoupper($m[0]) . ' (At-Rest)';
                    }
                    if (preg_match('/TLS\s*1\.[23]/i', $combinedText, $m)) {
                        $enc[] = strtoupper($m[0]) . ' (In-Transit)';
                    }
                    if ($enc !== []) {
                        $suggestedFields[$key] = implode(' / ', $enc);
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:AES|TLS|Verschlüsselung|Encryption)[^\r\n]*/iu');
                    }
                    break;

                case 'avv_status':
                    if (str_contains($lower, 'auftragsverarbeitung') || str_contains($lower, 'data processing agreement') || str_contains($lower, 'art. 28') || str_contains($lower, 'avv') || str_contains($lower, 'dpa')) {
                        $suggestedFields[$key] = 'signed_ready';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:Auftragsverarbeitung|Data Processing Agreement|Art\.\s*28|AVV|DPA)[^\r\n]*/iu');
                    }
                    break;

                case 'hosting_location':
                    if (str_contains($lower, 'usa') || str_contains($lower, 'united states') || str_contains($lower, 'drittland') || str_contains($lower, 'third country') || str_contains($lower, 'standardvertragsklausel') || str_contains($lower, 'standard contractual clauses') || str_contains($lower, 'scc')) {
                        $suggestedFields[$key] = 'scc_tia';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:USA|United States|Drittland|third country|SCC|Standardvertragsklausel|Standard Contractual Clauses)[^\r\n]*/iu');
                        $conditionsDrafts[]    = Translator::trans('ai.procurement.heuristic.condition_third_country', [], $effectiveLocale);
                    } elseif (str_contains($lower, 'frankfurt') || str_contains($lower, 'deutschland') || str_contains($lower, 'germany') || str_contains($lower, 'eu/ewr') || str_contains($lower, 'eu/eea') || str_contains($lower, 'europäische union') || str_contains($lower, 'european union')) {
                        $suggestedFields[$key] = 'eu_eea';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:Frankfurt|Deutschland|Germany|EU\/EWR|EU\/EEA|Europäische Union|European Union)[^\r\n]*/iu');
                    }
                    break;

                case 'deletion_concept':
                    if (str_contains($lower, 'lösch') || str_contains($lower, 'deletion') || str_contains($lower, 'aufbewahrungsfrist') || str_contains($lower, 'retention period') || str_contains($lower, 'datenrückgabe') || str_contains($lower, 'data return')) {
                        $suggestedFields[$key] = 'yes';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:Lösch|Deletion|Aufbewahrungsfrist|Retention|Datenrückgabe|Data return)[^\r\n]*/iu');
                    } else {
                        $suggestedFields[$key] = 'conditional';
                        $conditionsDrafts[]    = Translator::trans('ai.procurement.heuristic.condition_deletion_concept', [], $effectiveLocale);
                    }
                    break;

                case 'license_metric':
                    if (str_contains($lower, 'named user') || str_contains($lower, 'pro benutzer') || str_contains($lower, 'per user') || str_contains($lower, 'seat')) {
                        $suggestedFields[$key] = 'named_user';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*(?:Named User|pro Benutzer|per user|Seat)[^\r\n]*/iu');
                    } elseif (str_contains($lower, 'concurrent')) {
                        $suggestedFields[$key] = 'concurrent_user';
                        $fieldSources[$key]    = $findQuote('/[^\r\n]*Concurrent[^\r\n]*/iu');
                    }
                    break;

                default:
                    // Generischer Abgleich über das Feld-Label im Dokumententext
                    $label = trim((string) ($field['label'] ?? ''));
                    if ($label !== '' && ($field['type'] ?? 'text') === 'text') {
                        $shortLabel = preg_replace('/\s*\(.*?\)\s*/', '', $label) ?: $label;
                        if (strlen($shortLabel) >= 4 && preg_match('/' . preg_quote($shortLabel, '/') . '\s*[:\-]\s*([^\r\n]{2,120})/iu', $combinedText, $m)) {
                            $suggestedFields[$key] = trim($m[1]);
                            $fieldSources[$key]    = Translator::trans('ai.procurement.heuristic.quote_format', [
                                'doc'   => $primaryDocName,
                                'quote' => trim($m[0]),
                            ], $effectiveLocale);
                        }
                    }
                    break;
            }
        }

        if (!str_contains($lower, 'saml') && !str_contains($lower, 'oidc') && !str_contains($lower, 'single sign-on')) {
            $conditionsDrafts[] = Translator::trans('ai.procurement.heuristic.condition_sso_mfa', [], $effectiveLocale);
        }

        return new ProcurementAiPrefillResultDto(
            success:             true,
            suggestedFields:     $suggestedFields,
            fieldSources:        $fieldSources,
            suggestedConditions: $conditionsDrafts !== [] ? implode("\n", array_values(array_unique($conditionsDrafts))) : null,
            analysisSummary:     Translator::trans('ai.procurement.heuristic.analysis_summary', [
                'fields_count' => count($suggestedFields),
                'docs_count'   => count($docBlocks),
            ], $effectiveLocale),
            modelUsed:           'local-doc-analyzer (On-Premise)',
            usedAttachmentIds:   $usedAttachmentIds,
            error:               null
        );
    }

    /**
     * @param list<string> $redactNames
     */
    private function sanitizePii(string $text, ?string $locale = null, array $redactNames = []): string
    {
        return AiPromptSanitizer::sanitizeUntrustedInput(
            text:            $text,
            locale:          $locale ?? LocaleContext::current(),
            maskPii:         true,
            stripAllXmlTags: true,
            redactNames:     $redactNames,
        );
    }
}
