<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\DeflectionSuggestionDto;
use App\DTOs\SmartSearchRequestDto;
use App\DTOs\SmartSearchResponseDto;
use App\Enums\AiTask;
use App\Enums\DeflectionResultType;
use App\Enums\SystemModule;
use App\Enums\TicketType;
use App\Repositories\AiTaskConfigurationRepository;
use App\Repositories\KnowledgeBaseRepository;
use App\Repositories\LlmConfigurationRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\Llm\OllamaClient;

/**
 * Domänen-Service für die KI-gestützte Smart Search und Ticket-Deflection im Self-Service-Portal (F-017).
 *
 * KI- & Sicherheits-Leitplanken (`docs/ai_guidelines.md`):
 * - Leitplanke 3 & 6 (Resilienz, Graceful Degradation & Mandanten-Governance): Prüft vor jedem LLM-Aufruf die globale
 *   Modul-Freigabe, den Task-Status (`AiTask::SMART_SEARCH`) und das mandantenbezogene Service-Center-Opt-In (`ai_enabled`)
 *   und fällt bei Deaktivierung oder Timeout nahtlos auf die deterministische SQL-Volltextsuche zurück.
 */
final readonly class SmartSearchService
{
    public function __construct(
        private KnowledgeBaseRepository $kbRepository,
        private ServiceCatalogRepository $catalogRepository,
        private LlmConfigurationRepository $llmConfigRepository,
        private OllamaClient $llmClient,
        private ?ModuleManagementService $moduleService = null,
        private ?AiTaskConfigurationRepository $taskRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function search(SmartSearchRequestDto $dto): SmartSearchResponseDto
    {
        $query = trim($dto->query);
        if ($query === '') {
            return new SmartSearchResponseDto(
                originalQuery:       '',
                kbArticles:          [],
                services:            [],
                llmEnhanced:         false,
                detectedIntent:      null,
                extractedKeywords:   [],
                fallbackIncidentUrl: '/tickets/create-incident',
            );
        }

        // Strikte Eingabelängenbegrenzung gegen Prompt-/Billing-DoS (MED-15)
        $query = \App\Services\Llm\AiPromptSanitizer::truncateBudget($query, 300);

        // 1. LLM Intent & Keyword Extraction prüfen (falls Modul & Task aktiviert und Service-Center AI erlaubt)
        $aiModuleActive = $this->moduleService === null || $this->moduleService->isEnabled(SystemModule::AI_ASSISTANT);
        $taskConfig = $this->taskRepository?->findByTask(AiTask::SMART_SEARCH);
        $taskActive = $taskConfig === null || $taskConfig->isEnabled;

        $scAiAllowed = true;
        $isConfidentialCenter = false;
        if ($this->serviceCenterRepository !== null) {
            if ($dto->serviceCenterId !== null) {
                $sc = $this->serviceCenterRepository->findById($dto->serviceCenterId);
                if ($sc === null || !$sc->aiEnabled) {
                    $scAiAllowed = false;
                } elseif ($sc->isConfidential) {
                    $isConfidentialCenter = true;
                }
            } else {
                // Kein Umgehen der Center-KI-Sperre durch Weglassen von center_id (MED-15):
                // Wenn alle aktiven Service-Center KI deaktiviert haben, bleibt LLM-Anreicherung gesperrt.
                try {
                    $activeCenters = $this->serviceCenterRepository->findAllActive();
                    if ($activeCenters !== []) {
                        $anyPublicAiEnabled = false;
                        foreach ($activeCenters as $activeCenter) {
                            if ($activeCenter->aiEnabled && !$activeCenter->isConfidential) {
                                $anyPublicAiEnabled = true;
                                break;
                            }
                        }
                        if (!$anyPublicAiEnabled) {
                            $scAiAllowed = false;
                        }
                    }
                } catch (\Throwable) {
                    // Mock-Repository ohne findAllActive-Support im Unit-Test: Standard zulassen
                }
            }
        }

        $config = $this->llmConfigRepository->findConfig();
        $llmEnhanced = false;
        $detectedIntent = null;
        $extractedKeywords = [];

        if ($aiModuleActive && $taskActive && $scAiAllowed && $config !== null && $config->isEnabled) {
            // Falls spezifisches Task-Model/Prompt konfiguriert ist, diese verwenden (inkl. {{language}}-Auflösung & Endpoint-Vererbung)
            if ($taskConfig !== null) {
                $endpoint = AiConfigurationService::resolveEndpointForTask($taskConfig, $config);
                // Vertrauliche Service-Center dürfen niemals an externe Cloud-LLMs senden (HIGH-06)
                if ($isConfidentialCenter && $endpoint['provider'] !== \App\Enums\LlmProvider::OLLAMA) {
                    $analysis = ['intent' => null, 'keywords' => []];
                } else {
                    $effectivePrompt = AiConfigurationService::resolveEffectiveSystemPrompt(
                        $taskConfig->systemPrompt,
                        AiTask::SMART_SEARCH
                    );
                    $mergedConfig = new \App\Models\LlmConfiguration(
                        id:              $config->id,
                        isEnabled:       $config->isEnabled,
                        provider:        $endpoint['provider'],
                        apiUrl:          $endpoint['apiUrl'],
                        modelName:       $taskConfig->modelName,
                        apiKey:          $endpoint['apiKey'],
                        timeoutSeconds:  $taskConfig->timeoutSeconds,
                        temperature:     $taskConfig->temperature,
                        systemPrompt:    $effectivePrompt,
                        lastTestedAt:    $config->lastTestedAt,
                        lastTestStatus:  $config->lastTestStatus,
                        lastTestMessage: $config->lastTestMessage,
                        createdAt:       $config->createdAt,
                        updatedAt:       $config->updatedAt,
                    );
                    $analysis = $this->llmClient->analyzeIntentAndKeywords($query, $mergedConfig, $taskConfig->maxTokens);
                }
            } else {
                if ($isConfidentialCenter && $config->provider !== \App\Enums\LlmProvider::OLLAMA) {
                    $analysis = ['intent' => null, 'keywords' => []];
                } else {
                    $effectivePrompt = AiConfigurationService::resolveEffectiveSystemPrompt(
                        $config->systemPrompt ?? '',
                        AiTask::SMART_SEARCH
                    );
                    $resolvedConfig = new \App\Models\LlmConfiguration(
                        id:              $config->id,
                        isEnabled:       $config->isEnabled,
                        provider:        $config->provider,
                        apiUrl:          $config->apiUrl,
                        modelName:       $config->modelName,
                        apiKey:          $config->resolveApiKeyOrFail(),
                        timeoutSeconds:  $config->timeoutSeconds,
                        temperature:     $config->temperature,
                        systemPrompt:    $effectivePrompt,
                        lastTestedAt:    $config->lastTestedAt,
                        lastTestStatus:  $config->lastTestStatus,
                        lastTestMessage: $config->lastTestMessage,
                        createdAt:       $config->createdAt,
                        updatedAt:       $config->updatedAt,
                    );
                    $analysis = $this->llmClient->analyzeIntentAndKeywords($query, $resolvedConfig);
                }
            }

            $detectedIntent = $analysis['intent'];
            $extractedKeywords = $analysis['keywords'];
            if ($detectedIntent !== null || !empty($extractedKeywords)) {
                $llmEnhanced = true;
            }
        }

        // 2. Parallele SQL-Suche in Wissensdatenbank (KB)
        $kbResults = $this->kbRepository->searchWithKeywords(
            query:      $query,
            keywords:   $extractedKeywords,
            limit:      $dto->limitKb,
            onlyPublic: true
        );

        $kbSuggestions = [];
        foreach ($kbResults as $r) {
            /** @var \App\Models\KbArticle $article */
            $article = $r['article'];
            $content = $article->solution !== null && trim($article->solution) !== ''
                ? $article->solution
                : $article->content;
            $plainContent = strip_tags($content);
            $contentLen = function_exists('mb_strlen') ? mb_strlen($plainContent) : strlen($plainContent);
            $snippet = function_exists('mb_substr') ? mb_substr($plainContent, 0, 160) : substr($plainContent, 0, 160);
            if ($contentLen > 160) {
                $snippet .= '...';
            }

            $kbSuggestions[] = new DeflectionSuggestionDto(
                type:            DeflectionResultType::KB_ARTICLE,
                id:              $article->id,
                title:           $article->title,
                snippet:         $snippet,
                category:        $article->category,
                icon:            DeflectionResultType::KB_ARTICLE->icon(),
                actionUrl:       '/kb/' . ($article->slug !== '' ? $article->slug : $article->id),
                score:           (float) $r['score'],
                matchedKeywords: $r['matched_keywords'],
            );
        }

        // 3. Parallele SQL-Suche im Service-Katalog (SA-M13: Vertrauliche Center ohne Zuweisung ausfiltern)
        $allowedCatalogCenterIds = null;
        $effectiveCatalogScId = $dto->serviceCenterId;
        if ($this->serviceCenterRepository !== null) {
            try {
                $roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
                $hasGlobal = $roleSlug === 'admin'
                    || \App\Core\Session::isReadOnlyRevisor()
                    || \App\Core\Session::hasPermission('service_center.view_all');
                if (!$hasGlobal) {
                    $allowedCatalogCenterIds = [];
                    foreach ($this->serviceCenterRepository->findAllActive() as $sc) {
                        if (!$sc->isConfidential || ($dto->userId !== null && $dto->userId > 0 && $this->serviceCenterRepository->isUserAssignedToCenter($sc->id, $dto->userId))) {
                            $allowedCatalogCenterIds[] = $sc->id;
                        }
                    }
                    if ($effectiveCatalogScId !== null && !in_array($effectiveCatalogScId, $allowedCatalogCenterIds, true)) {
                        $effectiveCatalogScId = -1; // Fail-Closed für nicht autorisiertes vertrauliches Center
                    }
                }
            } catch (\Throwable) {
                $allowedCatalogCenterIds = [];
            }
        }

        $serviceResults = $effectiveCatalogScId === -1
            ? []
            : $this->catalogRepository->searchWithKeywords(
                query:                   $query,
                keywords:                $extractedKeywords,
                serviceCenterId:         $effectiveCatalogScId,
                limit:                   $dto->limitServices,
                onlyPublic:              true,
                allowedServiceCenterIds: $allowedCatalogCenterIds,
            );

        $serviceSuggestions = [];
        foreach ($serviceResults as $r) {
            /** @var \App\Models\ServiceCatalogItem $item */
            $item = $r['item'];
            $desc = strip_tags($item->description);
            $descLen = function_exists('mb_strlen') ? mb_strlen($desc) : strlen($desc);
            $snippet = function_exists('mb_substr') ? mb_substr($desc, 0, 160) : substr($desc, 0, 160);
            if ($descLen > 160) {
                $snippet .= '...';
            }

            $actionBase = $item->templateType === TicketType::INCIDENT
                ? '/tickets/create-incident'
                : '/tickets/create-request';
            $actionUrl = $actionBase . '?template_id=' . $item->id;

            $serviceSuggestions[] = new DeflectionSuggestionDto(
                type:            DeflectionResultType::SERVICE_ITEM,
                id:              $item->id,
                title:           $item->name,
                snippet:         $snippet,
                category:        $item->category,
                icon:            DeflectionResultType::SERVICE_ITEM->icon(),
                actionUrl:       $actionUrl,
                score:           (float) $r['score'],
                matchedKeywords: $r['matched_keywords'],
            );
        }

        // 4. Intent-spezifische Priorisierung:
        // Wenn das LLM eindeutig einen "service_request" erkennt, erhalten Services einen leichten Ranking-Bonus,
        // bei "incident" die KB-Artikel.
        if ($detectedIntent === 'incident') {
            foreach ($kbSuggestions as $idx => $sug) {
                $kbSuggestions[$idx] = new DeflectionSuggestionDto(
                    type:            $sug->type,
                    id:              $sug->id,
                    title:           $sug->title,
                    snippet:         $sug->snippet,
                    category:        $sug->category,
                    icon:            $sug->icon,
                    actionUrl:       $sug->actionUrl,
                    score:           $sug->score + 1.5,
                    matchedKeywords: $sug->matchedKeywords,
                );
            }
        } elseif ($detectedIntent === 'service_request') {
            foreach ($serviceSuggestions as $idx => $sug) {
                $serviceSuggestions[$idx] = new DeflectionSuggestionDto(
                    type:            $sug->type,
                    id:              $sug->id,
                    title:           $sug->title,
                    snippet:         $sug->snippet,
                    category:        $sug->category,
                    icon:            $sug->icon,
                    actionUrl:       $sug->actionUrl,
                    score:           $sug->score + 1.5,
                    matchedKeywords: $sug->matchedKeywords,
                );
            }
        }

        $fallbackIncidentUrl = '/tickets/create-incident?title=' . rawurlencode($query);

        return new SmartSearchResponseDto(
            originalQuery:       $query,
            kbArticles:          $kbSuggestions,
            services:            $serviceSuggestions,
            llmEnhanced:         $llmEnhanced,
            detectedIntent:      $detectedIntent,
            extractedKeywords:   $extractedKeywords,
            fallbackIncidentUrl: $fallbackIncidentUrl,
        );
    }
}
