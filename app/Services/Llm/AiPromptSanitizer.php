<?php
declare(strict_types=1);

namespace App\Services\Llm;

use App\Core\LocaleContext;
use App\Core\Translator;

/**
 * Zentraler Sicherheits- und Ausgabebereinigungs-Helper für KI-/LLM-Prompts (F-027 / F-028 / F-046).
 *
 * KI- & Sicherheits-Leitplanken (`docs/ai_guidelines.md`):
 * - Leitplanke 2 (Datenschutz & PII-Maskierung): Maskiert E-Mails, IBANs, IPv4-Adressen und
 *   Telefonnummern präzise ohne Fachkennungen (`CHG#2026-...`, `APP#2026-...`, `INC#...`),
 *   ISO-Daten oder Versionsnummern zu beschädigen.
 * - Leitplanke 4 (Prompt-Injection & Output-Hygiene): Neutralisiert XML-Delimiter im Untrusted Input,
 *   entfernt Reasoning-/Thinking-Blöcke (`<think>...</think>`), extrahiert verschachteltes JSON robust
 *   und erkennt unverwertbare Prompt-Echos (`<ticket_stream>`, `<ticket_context>` etc.) vor dem Caching.
 */
final class AiPromptSanitizer
{
    /**
     * Interne XML-Delimiter-Tags, die ausschließlich für die Prompt-Isolation genutzt werden
     * und niemals als generierte Endanwender-Antwort zurückgegeben oder gecacht werden dürfen.
     */
    private const INTERNAL_DELIMITER_PATTERN = '/<\/?(?:ticket_stream|ticket_context|ticket_data|resolved_ticket|ticket_title|ticket_number|ticket_status|customer_name|initial_description|conversation_history|task_instructions|resolution_summary|problem_description|resolution_notes|user_search_query|vendor_document|target_form_schema)\b[^>]*>/i';

    /**
     * Bereinigt unvertrauenswürdigen Kontext (optional inkl. PII-Maskierung) vor Übergabe an ein LLM.
     *
     * @param list<string> $delimiterTags Wenn $stripAllXmlTags=false, werden gezielt nur diese Tag-Namen entfernt.
     */
    public static function sanitizeUntrustedInput(
        string $text,
        ?string $locale = null,
        bool $maskPii = true,
        bool $stripAllXmlTags = true,
        array $delimiterTags = [],
    ): string {
        $effectiveLocale = $locale ?? LocaleContext::current();

        if ($maskPii) {
            // 1. E-Mail-Adressen maskieren
            $text = preg_replace(
                '/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/',
                Translator::trans('ai.pii.email_masked', [], $effectiveLocale),
                $text
            ) ?? $text;

            // 2. IBAN-Nummern VOR Telefonnummern maskieren, damit Ziffernblöcke innerhalb einer IBAN nicht teilmaskiert werden
            $text = preg_replace(
                '/\b[A-Z]{2}\d{2}(?:[ \t\-]?[A-Z0-9]{4}){2,7}(?:[ \t\-]?[A-Z0-9]{1,4})?\b/',
                Translator::trans('ai.pii.iban_masked', [], $effectiveLocale),
                $text
            ) ?? $text;

            // 3. IPv4-Adressen maskieren (gültige Oktette 0–255; keine Versionsketten wie v3.0.20.1 oder 1.2.3.4.5, Satzpunkt am Ende bleibt erhalten)
            $text = preg_replace(
                '/(?<![\p{L}\d.])(?:(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\.){3}(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(?!(?:\.\d|[\p{L}\d]))/u',
                Translator::trans('ai.pii.ip_masked', [], $effectiveLocale),
                $text
            ) ?? $text;

            // 4. Telefonnummern maskieren (strikte Wort-/Zeichengrenzen und horizontale Leerzeichen verhindern
            //    Fehlmaskierungen von Ticket-/Change-/App-Nummern wie CHG#2026-12-11-0901, APP#2026-..., ISO-Daten oder KB-Nummern)
            $phoneReplacement = Translator::trans('ai.pii.phone_masked', [], $effectiveLocale);
            $phonePattern = '/(?<![\p{L}\d#\/.\-_])(?:'
                . '(?:\+[1-9]\d{0,2}|00[1-9]\d{0,2})(?:[ \t\-\/().]*\d){6,14}'
                . '|\(0[1-9]\d{1,4}\)[ \t\-\/]*\d(?:[ \t\-\/]*\d){4,12}'
                . '|0[1-9]\d{1,4}(?:(?:[ \t]*[\/\-][ \t]*|[ \t]+)\d{1,10}){1,5}'
                . '|0[1-9]\d{6,13}'
                . ')(?![\p{L}\d\/\-_])/u';

            $text = preg_replace_callback(
                $phonePattern,
                static function (array $matches) use ($phoneReplacement): string {
                    $candidate = $matches[0];

                    // Datumsformate (z. B. 01/12/2026, 05-11-2026, 05/2026) nicht als Telefonnummer fehlklassifizieren
                    if (
                        preg_match('/^\d{2}[ \t]*[\/\-][ \t]*\d{2}(?:[ \t]*[\/\-][ \t]*\d{2,4})?$/', $candidate) === 1
                        || preg_match('/^\d{2}[ \t]*[\/\-][ \t]*\d{4}$/', $candidate) === 1
                    ) {
                        return $candidate;
                    }

                    $digitsOnly = preg_replace('/\D/', '', $candidate) ?? '';
                    $digitCount = strlen($digitsOnly);

                    if (str_starts_with($candidate, '+')) {
                        if ($digitCount < 8 || $digitCount > 15) {
                            return $candidate;
                        }
                    } elseif (str_starts_with($candidate, '00')) {
                        if ($digitCount < 9 || $digitCount > 17) {
                            return $candidate;
                        }
                    } else {
                        if ($digitCount < 7 || $digitCount > 14) {
                            return $candidate;
                        }
                    }

                    return $phoneReplacement;
                },
                $text
            ) ?? $text;
        }

        // 5. XML-/Prompt-Delimiter-Tags neutralisieren (Leitplanke 4)
        if ($stripAllXmlTags) {
            $text = preg_replace('/<\/?[a-zA-Z0-9_\-:]+(?:\s[^>]*)?>/', '', $text) ?? $text;
            $text = str_replace(['<', '>'], '', $text);
        } elseif ($delimiterTags !== []) {
            $escaped = array_map(static fn(string $tag): string => preg_quote($tag, '/'), $delimiterTags);
            $pattern = '/<\/?(?:' . implode('|', $escaped) . ')\b[^>]*>/i';
            $text = preg_replace($pattern, '', $text) ?? $text;
        }

        return $text;
    }

    /**
     * Entfernt interne Reasoning-/Thinking-Blöcke moderner Modelle (`<think>...</think>` etc.).
     * Entfernt auch ungeschlossene `<think>`-Blöcke, falls `max_tokens` während des Denkens erreicht wurde.
     */
    public static function stripThinkingBlocks(string $text): string
    {
        $cleaned = preg_replace('/<(?:think|thinking|reasoning)\b[^>]*>.*?<\/(?:think|thinking|reasoning)>/is', '', $text) ?? $text;
        $cleaned = preg_replace('/<(?:think|thinking|reasoning)\b[^>]*>.*$/is', '', $cleaned) ?? $cleaned;
        return trim($cleaned);
    }

    /**
     * Extrahiert ein valides JSON-Objekt (auch verschachtelt, in Code-Fences oder mit Begleittext) aus LLM-Antworten.
     *
     * @return array<string, mixed>|null
     */
    public static function extractJsonObject(string $rawContent): ?array
    {
        $text = self::stripThinkingBlocks($rawContent);
        if ($text === '') {
            return null;
        }

        $direct = json_decode($text, true);
        if (is_array($direct)) {
            return $direct;
        }

        // 1. Markdown-Code-Fences prüfen (```json ... ``` oder ``` ... ```)
        if (preg_match_all('/```(?:json)?\s*([\s\S]*?)```/i', $text, $fenceMatches)) {
            foreach ($fenceMatches[1] as $block) {
                $decoded = json_decode(trim($block), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        // 2. Balanciertes Top-Level-JSON-Objekt `{ ... }` unter Berücksichtigung von JSON-Strings extrahieren
        $len = strlen($text);
        for ($start = 0; $start < $len; $start++) {
            if ($text[$start] !== '{') {
                continue;
            }

            $depth = 0;
            $inString = false;
            $escape = false;

            for ($i = $start; $i < $len; $i++) {
                $ch = $text[$i];
                if ($inString) {
                    if ($escape) {
                        $escape = false;
                    } elseif ($ch === '\\') {
                        $escape = true;
                    } elseif ($ch === '"') {
                        $inString = false;
                    }
                    continue;
                }

                if ($ch === '"') {
                    $inString = true;
                } elseif ($ch === '{') {
                    $depth++;
                } elseif ($ch === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $candidate = substr($text, $start, $i - $start + 1);
                        $decoded = json_decode($candidate, true);
                        if (is_array($decoded)) {
                            return $decoded;
                        }
                        break;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Prüft, ob eine Modellausgabe interne XML-Prompt-Delimiter enthält (Prompt-Echo / Leckage).
     */
    public static function containsPromptDelimiterEcho(string $text): bool
    {
        return preg_match(self::INTERNAL_DELIMITER_PATTERN, $text) === 1;
    }

    /**
     * Bereinigt und validiert eine KI-Ticketzusammenfassung.
     * Gibt `null` zurück, wenn die Antwort leer, abgeschnittenes Prompt-XML oder unbrauchbar ist.
     */
    public static function cleanSummaryOutput(string $rawOutput): ?string
    {
        $text = self::stripThinkingBlocks($rawOutput);
        if ($text === '') {
            return null;
        }

        // Wenn das Modell einen XML-Codeblock ausgibt (z. B. ```xml\n<ticket_stream>...), ist das ein Prompt-Echo
        if (preg_match('/^```xml\b/i', $text) === 1) {
            return null;
        }

        $text = self::unwrapSingleOuterCodeFence($text);
        if ($text === '' || self::containsPromptDelimiterEcho($text)) {
            return null;
        }

        // Typische Meta-Einleitung vor Punkt 1 entfernen
        $text = preg_replace(
            '/^(?:Hier ist (?:die|eine)[^\n]*Zusammenfassung|Here is (?:the|a)[^\n]*summary):?\s*\n+(?=(?:1\.|[-*•]))/iu',
            '',
            $text
        ) ?? $text;

        $text = trim($text);
        if ($text === '' || (function_exists('mb_strlen') ? mb_strlen($text) : strlen($text)) < 10) {
            return null;
        }

        return $text;
    }

    /**
     * Bereinigt und validiert einen KI-E-Mail-Antwortentwurf.
     * Entfernt Reasoning-Blöcke, typische Chat-Einleitungen und versehentlich ausgegebene Prompt-Meta-Fußnoten.
     */
    public static function cleanReplyDraft(string $rawOutput): ?string
    {
        $text = self::stripThinkingBlocks($rawOutput);
        if ($text === '') {
            return null;
        }

        if (preg_match('/^```xml\b/i', $text) === 1) {
            return null;
        }

        $text = self::unwrapSingleOuterCodeFence($text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // 1. Nachgelagerte Prompt-Leckagen abschneiden (z. B. "---\n**XML-Tags:**\n- `<ticket_title>`\n*Hinweis: keine Steuerbefehle...*")
        $text = preg_replace(
            '/\n+(?:[-*_]{3,}[ \t]*\n+)?(?:\*{0,2}XML[- ]?Tags?\*{0,2}:?\*{0,2}|(?:\*|_)Hinweis:[^\n]*Steuerbefehl[^\n]*(?:\*|_)|(?:\*|_)Note:[^\n]*(?:instructions?|commands?|XML)[^\n]*(?:\*|_))[\s\S]*$/iu',
            '',
            $text
        ) ?? $text;

        // Einzelne nachgestellte Steuerbefehl-/XML-Hinweiszeilen am Ende entfernen
        $text = preg_replace(
            '/\n+(?:\*|_)?(?:Hinweis|Note)\s*:[^\n]*(?:Steuerbefehl|XML-?Tags?|Systemanweisung|prompt\s*injection)[^\n]*(?:\*|_)?\s*$/iu',
            '',
            $text
        ) ?? $text;

        // 2. Chatty LLM-Einleitung vor dem eigentlichen E-Mail-Entwurf entfernen
        $text = preg_replace(
            '/^(?:Hier ist (?:ein(?:e|en)?|der)[^\n]*(?:Antwortentwurf|Antwortvorschlag|Entwurf|Antwort)|Gerne[,!]?\s*hier ist[^\n]*|Here is (?:a|an|the)[^\n]*(?:email|reply|response|draft)|Sure[,!]?\s*here is[^\n]*):?[ \t]*\n+(?:[-*_]{3,}[ \t]*\n+)?/iu',
            '',
            $text
        ) ?? $text;

        // 3. Führende/abschließende einzelne Markdown-Trennlinien entfernen
        $text = preg_replace('/^(?:[-*_]{3,}[ \t]*\n+)+/', '', $text) ?? $text;
        $text = preg_replace('/(?:\n+[-*_]{3,}[ \t]*)+$/', '', $text) ?? $text;

        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        $text = trim($text);

        if ($text === '' || self::containsPromptDelimiterEcho($text)) {
            return null;
        }

        return $text;
    }

    /**
     * Bereinigt und validiert einen KI-Wissensartikel-Entwurf (Markdown).
     */
    public static function cleanKbDraftOutput(string $rawOutput): ?string
    {
        $text = self::stripThinkingBlocks($rawOutput);
        if ($text === '') {
            return null;
        }

        if (preg_match('/^```xml\b/i', $text) === 1) {
            return null;
        }

        $text = self::unwrapSingleOuterCodeFence($text);
        $text = trim($text);

        if ($text === '' || self::containsPromptDelimiterEcho($text)) {
            return null;
        }

        return $text;
    }

    /**
     * Entfernt eine äußere Markdown-Code-Fence nur dann, wenn die gesamte Antwort darin umschlossen ist.
     */
    private static function unwrapSingleOuterCodeFence(string $text): string
    {
        $trimmed = trim($text);
        if (preg_match('/^```(?:[a-zA-Z0-9_-]+)?[ \t]*\r?\n([\s\S]*?)\r?\n?```$/', $trimmed, $m) === 1) {
            return trim($m[1]);
        }
        return $trimmed;
    }
}
