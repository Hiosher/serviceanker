<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Translator;
use App\DTOs\CmdbNumberingRuleDto;
use App\DTOs\CmdbNumberPreviewDto;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberField;
use App\Enums\CmdbNumberResetPeriod;
use App\Exceptions\ValidationException;
use App\Models\CmdbTypeTemplate;
use App\Models\CustomCiType;
use App\Repositories\CmdbNumberSequenceRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Domänen-Service für konfigurierbare CMDB-Nummernkreise (CI-Nummer & Inventarnummer, F-107).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Validiert und rendert Nummernschemata mit geschweiften Datums-Platzhaltern
 *   (`{JJ}`/`{YY}`, `{JJJJ}`/`{YYYY}`, `{MM}`, `{TT}`/`{DD}`) sowie genau einer `#`-Laufnummernfolge (`1–10` Stellen).
 * - Erzwingt Plausibilität zwischen Reset-Periode und Datums-Platzhaltern sowie DB-Spaltenlängen
 *   (`ci_number` ≤ 32 Zeichen, `asset_tag` ≤ 60 Zeichen).
 * - Verwaltet persistente, transaktionssichere Zähler (`cmdb_number_sequences`) inkl. optionalem
 *   gemeinsamem Inventar-Zählerkreis (`_shared`), automatischem Kollisions-Skip über bereits manuell
 *   vergebene Nummern in `configuration_items` und serverseitiger Durchsetzung von Überschreibungs-Sperren.
 * - Manuelle Überschreibungen verändern den Zählerstand nicht.
 */
final readonly class CmdbNumberingService
{
    private const MAX_HASH_DIGITS    = 10;
    private const MAX_COLLISION_SKIP = 10000;
    private const MAX_PREVIEW_SKIP   = 1000;

    /** @var list<string> */
    private const ALLOWED_DATE_TOKENS = [
        '{JJ}', '{YY}',
        '{JJJJ}', '{YYYY}',
        '{MM}',
        '{TT}', '{DD}',
    ];

    private CmdbTypeTemplateRepository $templateRepository;
    private CmdbNumberSequenceRepository $sequenceRepository;

    public function __construct(
        private PDO $pdo,
        private ClockInterface $clock,
        ?CmdbTypeTemplateRepository $templateRepository = null,
        ?CmdbNumberSequenceRepository $sequenceRepository = null,
    ) {
        $this->templateRepository = $templateRepository ?? new CmdbTypeTemplateRepository($this->pdo);
        $this->sequenceRepository = $sequenceRepository ?? new CmdbNumberSequenceRepository($this->pdo);
    }

    // =========================================================================
    // 1. MUSTER-VALIDIERUNG & FORMATIERUNG
    // =========================================================================

    /**
     * Prüft ein konfiguriertes Muster gegen Syntax-, Längen- und Reset-Regeln.
     * Gibt bei leerem String `null` zurück; bei Ungültigkeit wird eine `ValidationException` geworfen.
     */
    public function validatePattern(
        ?string $rawPattern,
        CmdbNumberField $field,
        CmdbNumberResetPeriod $resetPeriod,
        ?string $contextLabel = null,
    ): ?string {
        $pattern = $rawPattern !== null ? trim($rawPattern) : '';
        if ($pattern === '') {
            return null;
        }

        $fieldLabel = $contextLabel ?? $field->label();

        if (strlen($pattern) > 80) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.pattern_too_long', [
                'field' => $fieldLabel,
                'max'   => 80,
            ]));
        }

        // Unbekannte geschweifte Platzhalter erkennen
        if (preg_match_all('/\{[^}]*\}/', $pattern, $braceMatches) && !empty($braceMatches[0])) {
            foreach ($braceMatches[0] as $token) {
                if (!in_array($token, self::ALLOWED_DATE_TOKENS, true)) {
                    throw new ValidationException(Translator::trans('cmdb.numbering_errors.unknown_placeholder', [
                        'field' => $fieldLabel,
                        'token' => $token,
                    ]));
                }
            }
        }

        // Alle gültigen Datums-Tokens entfernen und auf verbleibende ungeschlossene Klammern oder unerlaubte Zeichen prüfen
        $withoutTokens = str_replace(self::ALLOWED_DATE_TOKENS, '', $pattern);
        if (str_contains($withoutTokens, '{') || str_contains($withoutTokens, '}')) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.malformed_braces', [
                'field' => $fieldLabel,
            ]));
        }

        if (!preg_match('/^[A-Za-z0-9._:\/#-]+$/', $withoutTokens)) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.invalid_characters', [
                'field' => $fieldLabel,
            ]));
        }

        // Genau eine zusammenhängende #-Folge (1..10 Stellen) erzwingen
        preg_match_all('/#+/', $withoutTokens, $hashMatches);
        $hashRuns = $hashMatches[0] ?? [];
        if (count($hashRuns) === 0) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.missing_sequence_hashes', [
                'field' => $fieldLabel,
            ]));
        }
        if (count($hashRuns) > 1) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.multiple_sequence_hashes', [
                'field' => $fieldLabel,
            ]));
        }
        if (strlen($hashRuns[0]) > self::MAX_HASH_DIGITS) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.too_many_sequence_hashes', [
                'field' => $fieldLabel,
                'max'   => self::MAX_HASH_DIGITS,
            ]));
        }

        // Reset-Periode gegen vorhandene Datums-Platzhalter prüfen
        $hasYear = str_contains($pattern, '{JJ}')
            || str_contains($pattern, '{YY}')
            || str_contains($pattern, '{JJJJ}')
            || str_contains($pattern, '{YYYY}');
        $hasMonth = str_contains($pattern, '{MM}');

        if ($resetPeriod === CmdbNumberResetPeriod::YEARLY && !$hasYear) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.yearly_requires_year_token', [
                'field' => $fieldLabel,
            ]));
        }

        if ($resetPeriod === CmdbNumberResetPeriod::MONTHLY && (!$hasYear || !$hasMonth)) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.monthly_requires_year_and_month_tokens', [
                'field' => $fieldLabel,
            ]));
        }

        // Gerenderte Beispiel-Länge gegen das DB-Spaltenlimit prüfen
        $sample = $this->formatNumber($pattern, 1, new DateTimeImmutable('2026-12-31 00:00:00'), $field);
        if (strlen($sample) > $field->maxLength()) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.rendered_too_long', [
                'field' => $fieldLabel,
                'max'   => $field->maxLength(),
            ]));
        }

        return $pattern;
    }

    /**
     * Validiert die vollständige Nummernkonfiguration beim Speichern einer CMDB-Typ-Vorlage
     * inkl. Kompatibilitätsprüfung aller beteiligten Typen im gemeinsamen Inventar-Zählerkreis.
     *
     * @return array{ci_pattern: ?string, asset_pattern: ?string}
     */
    public function validateTemplateRules(
        CiType|CustomCiType $ciType,
        CmdbNumberingRuleDto $ciRule,
        CmdbNumberingRuleDto $assetRule,
    ): array {
        $ciPattern = $this->validatePattern(
            $ciRule->pattern,
            CmdbNumberField::CI_NUMBER,
            $ciRule->resetPeriod,
        );

        $assetPattern = $this->validatePattern(
            $assetRule->pattern,
            CmdbNumberField::ASSET_TAG,
            $assetRule->resetPeriod,
        );

        if ($ciRule->nextCounter !== null && $ciRule->nextCounter < 1) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.invalid_next_counter', [
                'field' => CmdbNumberField::CI_NUMBER->label(),
            ]));
        }
        if ($assetRule->nextCounter !== null && $assetRule->nextCounter < 1) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.invalid_next_counter', [
                'field' => CmdbNumberField::ASSET_TAG->label(),
            ]));
        }

        // Gemeinsamer Inventar-Zählerkreis: alle anderen beteiligten Typen müssen zum gemeinsamen Reset-Modus passen
        if ($assetPattern !== null && $assetRule->counterScope === CmdbNumberCounterScope::SHARED) {
            $otherShared = $this->templateRepository->findWithSharedAssetTagScope($ciType);
            foreach ($otherShared as $otherTpl) {
                if ($otherTpl->assetTagPattern === null) {
                    continue;
                }
                $this->validatePattern(
                    $otherTpl->assetTagPattern,
                    CmdbNumberField::ASSET_TAG,
                    $assetRule->resetPeriod,
                    CmdbNumberField::ASSET_TAG->label() . ' (' . $otherTpl->displayLabel() . ')',
                );
            }
        }

        return [
            'ci_pattern'    => $ciPattern,
            'asset_pattern' => $assetPattern,
        ];
    }

    /**
     * Ersetzt Datums-Tokens und die `#`-Folge. Überläufe (z. B. 10000 bei `####`) wachsen sauber mit
     * und werden gegen das DB-Feldlimit geprüft.
     */
    public function formatNumber(
        string $pattern,
        int $sequenceNumber,
        DateTimeImmutable $date,
        ?CmdbNumberField $field = null,
    ): string {
        $seq = max(1, $sequenceNumber);
        $rendered = str_replace(
            ['{JJJJ}', '{YYYY}', '{JJ}', '{YY}', '{MM}', '{TT}', '{DD}'],
            [
                $date->format('Y'),
                $date->format('Y'),
                $date->format('y'),
                $date->format('y'),
                $date->format('m'),
                $date->format('d'),
                $date->format('d'),
            ],
            $pattern,
        );

        $rendered = (string) preg_replace_callback('/#+/', static function (array $match) use ($seq): string {
            $width = strlen($match[0]);
            return str_pad((string) $seq, $width, '0', STR_PAD_LEFT);
        }, $rendered, 1);

        if ($field !== null && strlen($rendered) > $field->maxLength()) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.rendered_too_long', [
                'field' => $field->label(),
                'max'   => $field->maxLength(),
            ]));
        }

        return $rendered;
    }

    // =========================================================================
    // 2. SEITENEFFEKTFREIE VORSCHAU & ADMIN-ZÄHLERINFORMATIONEN
    // =========================================================================

    public function previewForType(CiType|CustomCiType $ciType, ?DateTimeImmutable $now = null): CmdbNumberPreviewDto
    {
        $refDate = $now ?? $this->clock->now();
        $template = $this->findTemplateSafely($ciType);

        $ciRule = $template?->ciNumberRule() ?? new CmdbNumberingRuleDto(
            pattern:                 null,
            resetPeriod:             CmdbNumberResetPeriod::YEARLY,
            allowManual:             true,
            counterScope:            CmdbNumberCounterScope::PER_TYPE,
            autoOnAutomatedChannels: true,
        );
        $assetRule = $template?->assetTagRule() ?? new CmdbNumberingRuleDto(
            pattern:                 null,
            resetPeriod:             CmdbNumberResetPeriod::NEVER,
            allowManual:             true,
            counterScope:            CmdbNumberCounterScope::PER_TYPE,
            autoOnAutomatedChannels: false,
        );

        $ciScopeKey = $ciType->value;
        $ciPeriodKey = $ciRule->resetPeriod->periodKey($refDate);
        $ciLast = $this->sequenceRepository->findLastNumber(CmdbNumberField::CI_NUMBER, $ciScopeKey, $ciPeriodKey);
        $ciNext = $ciRule->hasPattern()
            ? $this->computeNextFreePreview((string) $ciRule->pattern, CmdbNumberField::CI_NUMBER, $ciLast, $refDate)
            : null;

        $assetScopeKey = $assetRule->counterScope->scopeKey($ciType);
        $assetPeriodKey = $assetRule->resetPeriod->periodKey($refDate);
        $assetLast = $this->sequenceRepository->findLastNumber(CmdbNumberField::ASSET_TAG, $assetScopeKey, $assetPeriodKey);
        $assetNext = $assetRule->hasPattern()
            ? $this->computeNextFreePreview((string) $assetRule->pattern, CmdbNumberField::ASSET_TAG, $assetLast, $refDate)
            : null;

        return new CmdbNumberPreviewDto(
            ciType:                 $ciType,
            ciNumberHasPattern:     $ciRule->hasPattern(),
            ciNumberPattern:        $ciRule->pattern,
            ciNumberNext:           $ciNext,
            ciNumberAllowManual:    $ciRule->allowManual,
            ciNumberResetPeriod:    $ciRule->resetPeriod,
            ciNumberCurrentCounter: $ciLast,
            assetTagHasPattern:     $assetRule->hasPattern(),
            assetTagPattern:        $assetRule->pattern,
            assetTagNext:           $assetNext,
            assetTagAllowManual:    $assetRule->allowManual,
            assetTagAutoChannels:   $assetRule->autoOnAutomatedChannels,
            assetTagResetPeriod:    $assetRule->resetPeriod,
            assetTagCounterScope:   $assetRule->counterScope,
            assetTagCurrentCounter: $assetLast,
        );
    }

    /**
     * @return array<string, CmdbNumberPreviewDto>
     */
    public function previewAllTypes(?DateTimeImmutable $now = null): array
    {
        $refDate = $now ?? $this->clock->now();
        $result = [];
        foreach (CiType::cases() as $ciType) {
            $result[$ciType->value] = $this->previewForType($ciType, $refDate);
        }

        try {
            foreach ($this->templateRepository->findAll() as $tpl) {
                if (!isset($result[$tpl->ciType->value])) {
                    $result[$tpl->ciType->value] = $this->previewForType($tpl->ciType, $refDate);
                }
            }
        } catch (Throwable) {
            // Altdatenbanken ohne cmdb_type_templates tolerieren
        }

        return $result;
    }

    /**
     * Liefert Metadaten zum aktuellen Zählerkreis für das Admin-Vorlagenformular (inkl. gemeinsamem Zählerkreis).
     *
     * @return array{
     *     ci_last_number: int,
     *     ci_next_number: int,
     *     ci_period_key: string,
     *     asset_last_number: int,
     *     asset_next_number: int,
     *     asset_period_key: string,
     *     shared_reset_period: string,
     *     shared_last_number: int,
     *     shared_next_number: int,
     *     shared_period_key: string,
     *     shared_types: list<array{value: string, label: string}>
     * }
     */
    public function getAdminCounterMetadata(CiType|CustomCiType|null $ciType = null, ?CmdbTypeTemplate $template = null, ?DateTimeImmutable $now = null): array
    {
        $refDate = $now ?? $this->clock->now();
        $tpl = $template ?? ($ciType !== null ? $this->templateRepository->findByType($ciType) : null);

        $ciReset = $tpl?->ciNumberResetPeriod ?? CmdbNumberResetPeriod::YEARLY;
        $ciPeriodKey = $ciReset->periodKey($refDate);
        $ciLast = $ciType !== null
            ? $this->sequenceRepository->findLastNumber(CmdbNumberField::CI_NUMBER, $ciType->value, $ciPeriodKey)
            : 0;

        $assetReset = $tpl?->assetTagResetPeriod ?? CmdbNumberResetPeriod::NEVER;
        $assetScope = $tpl?->assetTagCounterScope ?? CmdbNumberCounterScope::PER_TYPE;
        $assetPeriodKey = $assetReset->periodKey($refDate);
        $assetLast = $ciType !== null
            ? $this->sequenceRepository->findLastNumber(
                CmdbNumberField::ASSET_TAG,
                $assetScope->scopeKey($ciType),
                $assetPeriodKey,
            )
            : 0;

        // Gemeinsamer Inventar-Zählerkreis (auch als Referenz beim Umschalten im Formular)
        $sharedTemplates = $this->templateRepository->findWithSharedAssetTagScope();
        $sharedReset = $sharedTemplates !== []
            ? $sharedTemplates[0]->assetTagResetPeriod
            : ($assetScope === CmdbNumberCounterScope::SHARED ? $assetReset : CmdbNumberResetPeriod::NEVER);
        $sharedPeriodKey = $sharedReset->periodKey($refDate);
        $sharedLast = $this->sequenceRepository->findLastNumber(
            CmdbNumberField::ASSET_TAG,
            CmdbNumberCounterScope::SHARED_SCOPE_KEY,
            $sharedPeriodKey,
        );

        $sharedTypes = [];
        foreach ($sharedTemplates as $st) {
            $sharedTypes[] = [
                'value' => $st->ciType->value,
                'label' => $st->displayLabel(),
            ];
        }

        return [
            'ci_last_number'      => $ciLast,
            'ci_next_number'      => $ciLast + 1,
            'ci_period_key'       => $ciPeriodKey,
            'asset_last_number'   => $assetLast,
            'asset_next_number'   => $assetLast + 1,
            'asset_period_key'    => $assetPeriodKey,
            'shared_reset_period' => $sharedReset->value,
            'shared_last_number'  => $sharedLast,
            'shared_next_number'  => $sharedLast + 1,
            'shared_period_key'   => $sharedPeriodKey,
            'shared_types'        => $sharedTypes,
        ];
    }

    /**
     * Aktualisiert einen Sequenz-Zähler auf den vom Admin gewünschten nächsten Startwert (`nextNumber >= 1`).
     */
    public function setNextCounter(
        CmdbNumberField $field,
        string $scopeKey,
        CmdbNumberResetPeriod $resetPeriod,
        int $nextNumber,
        ?DateTimeImmutable $now = null,
    ): int {
        if ($nextNumber < 1) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.invalid_next_counter', [
                'field' => $field->label(),
            ]));
        }

        $refDate = $now ?? $this->clock->now();
        $periodKey = $resetPeriod->periodKey($refDate);
        $newLastNumber = $nextNumber - 1;

        $this->sequenceRepository->saveLastNumber($field, $scopeKey, $periodKey, $newLastNumber);
        return $newLastNumber;
    }

    /**
     * Bereinigt typ-eigene Nummernsequenzen nach dem Löschen eines benutzerdefinierten Gerätetyps (F-109).
     */
    public function deleteSequencesForType(string $typeKey): void
    {
        $this->sequenceRepository->deleteByScopeKey($typeKey);
    }

    // =========================================================================
    // 3. ATOMARE NUMMERNVERGABE & KOLLISIONS-SKIP
    // =========================================================================

    /**
     * Ermittelt und reserviert CI-Nummer und Inventarnummer für eine CI-Neuanlage.
     *
     * Invariante:
     * - Auf dem Web-UI (`$isAutomatedChannel = false`) wird eine Vorlagen-Sperre (`allowManual = false`)
     *   strikt serverseitig durchgesetzt.
     * - Manuelle Überschreibungen lassen den Sequenz-Zähler unverändert.
     * - Auf automatischen Anlagewegen (`$isAutomatedChannel = true`) wird `asset_tag` nur erzeugt,
     *   wenn `asset_tag_auto_channels` in der Vorlage explizit aktiviert ist.
     *
     * @return array{ci_number: ?string, asset_tag: ?string}
     */
    public function resolveForCreate(
        CiType|CustomCiType $ciType,
        ?string $providedCiNumber,
        ?string $providedAssetTag,
        bool $isAutomatedChannel = false,
        ?DateTimeImmutable $now = null,
    ): array {
        $refDate = $now ?? $this->clock->now();
        $template = $this->findTemplateSafely($ciType);

        $cleanCi = $providedCiNumber !== null ? trim($providedCiNumber) : '';
        $cleanAsset = $providedAssetTag !== null ? trim($providedAssetTag) : '';

        $ciRule = $template?->ciNumberRule();
        $assetRule = $template?->assetTagRule();

        // 1. CI-Nummer auflösen
        $resolvedCi = $cleanCi !== '' ? $cleanCi : null;
        if ($ciRule !== null && $ciRule->hasPattern()) {
            if (!$isAutomatedChannel && !$ciRule->allowManual && $cleanCi !== '') {
                throw new ValidationException(Translator::trans('cmdb.numbering_errors.manual_override_locked', [
                    'field' => CmdbNumberField::CI_NUMBER->label(),
                    'type'  => $ciType->label(),
                ]));
            }
            if ($cleanCi === '') {
                $resolvedCi = $this->generateNextNumber($ciType, CmdbNumberField::CI_NUMBER, $refDate, $template);
            }
        }

        // 2. Inventarnummer (asset_tag) auflösen
        $resolvedAsset = $cleanAsset !== '' ? $cleanAsset : null;
        if ($assetRule !== null && $assetRule->hasPattern()) {
            if (!$isAutomatedChannel && !$assetRule->allowManual && $cleanAsset !== '') {
                throw new ValidationException(Translator::trans('cmdb.numbering_errors.manual_override_locked', [
                    'field' => CmdbNumberField::ASSET_TAG->label(),
                    'type'  => $ciType->label(),
                ]));
            }
            if ($cleanAsset === '') {
                if (!$isAutomatedChannel || $assetRule->autoOnAutomatedChannels) {
                    $resolvedAsset = $this->generateNextNumber($ciType, CmdbNumberField::ASSET_TAG, $refDate, $template);
                }
            }
        }

        return [
            'ci_number' => $resolvedCi,
            'asset_tag' => $resolvedAsset,
        ];
    }

    /**
     * Erzeugt atomar die nächste freie Nummer für den gegebenen CI-Typ und das Zielfeld
     * und persistiert den neuen Zählerstand in `cmdb_number_sequences`.
     * Gibt `null` zurück, wenn für das Feld kein Muster hinterlegt ist.
     */
    public function generateNextNumber(
        CiType|CustomCiType $ciType,
        CmdbNumberField $field,
        ?DateTimeImmutable $now = null,
        ?CmdbTypeTemplate $preloadedTemplate = null,
    ): ?string {
        $template = $preloadedTemplate ?? $this->findTemplateSafely($ciType);
        if ($template === null) {
            return null;
        }

        $rule = $field === CmdbNumberField::CI_NUMBER
            ? $template->ciNumberRule()
            : $template->assetTagRule();

        if (!$rule->hasPattern()) {
            return null;
        }

        $pattern = trim((string) $rule->pattern);
        $refDate = $now ?? $this->clock->now();
        $scopeKey = $field === CmdbNumberField::ASSET_TAG
            ? $rule->counterScope->scopeKey($ciType)
            : $ciType->value;
        $periodKey = $rule->resetPeriod->periodKey($refDate);

        $startedTx = false;
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $lastNumber = $this->sequenceRepository->ensureAndLockLastNumber($field, $scopeKey, $periodKey);
            $candidateSeq = $lastNumber;
            $generated = null;

            for ($attempt = 0; $attempt < self::MAX_COLLISION_SKIP; $attempt++) {
                $candidateSeq++;
                $candidate = $this->formatNumber($pattern, $candidateSeq, $refDate, $field);
                if (!$this->sequenceRepository->existsInConfigurationItems($field, $candidate)) {
                    $generated = $candidate;
                    break;
                }
            }

            if ($generated === null) {
                throw new ValidationException(Translator::trans('cmdb.numbering_errors.sequence_exhausted', [
                    'field' => $field->label(),
                    'type'  => $ciType->label(),
                ]));
            }

            $this->sequenceRepository->saveLastNumber($field, $scopeKey, $periodKey, $candidateSeq);

            if ($startedTx) {
                $this->pdo->commit();
            }

            return $generated;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function computeNextFreePreview(
        string $pattern,
        CmdbNumberField $field,
        int $lastNumber,
        DateTimeImmutable $refDate,
    ): ?string {
        $seq = $lastNumber;
        for ($i = 0; $i < self::MAX_PREVIEW_SKIP; $i++) {
            $seq++;
            try {
                $candidate = $this->formatNumber($pattern, $seq, $refDate, $field);
            } catch (ValidationException) {
                return null;
            }
            if (!$this->sequenceRepository->existsInConfigurationItems($field, $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Lädt eine Typ-Vorlage fehlertolerant für isolierte Mock-/Altdatenbanken ohne `cmdb_type_templates`-Tabelle.
     */
    private function findTemplateSafely(CiType|CustomCiType $ciType): ?CmdbTypeTemplate
    {
        try {
            return $this->templateRepository->findByType($ciType);
        } catch (Throwable) {
            return null;
        }
    }
}
