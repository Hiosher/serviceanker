<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\EmailAuthEvaluationDto;
use App\DTOs\InboundEmailDto;
use App\Enums\MailAuthCheckMode;
use App\Models\MailAccount;

/**
 * Wertet RFC-8601-Authentication-Results (DMARC, DKIM, SPF) für eingehende E-Mails aus (F-118).
 *
 * Sicherheits-Invarianten:
 * - Prüft geordnete Multi-Value-Header (`headerLines`), damit nachgelagerte Fake-Header
 *   eines Absenders den obersten vertrauenswürdigen Mail-Gateway-Header nicht verdrängen.
 * - Bei konfigurierter `trustedAuthservId` (kommagetrennte Host-Allowlist) werden ausschließlich
 *   Header dieses Gateways akzeptiert; bei leerer Konfiguration nur der oberste Header.
 * - Prüft Domain-Alignment gegen die Absenderadresse in `From:` (RFC 7489 Prinzip).
 */
final readonly class EmailAuthenticationService
{
    public function evaluate(InboundEmailDto $email, ?MailAccount $account = null): EmailAuthEvaluationDto
    {
        $mode = $account?->authCheckMode ?? MailAuthCheckMode::OFF;
        if ($mode === MailAuthCheckMode::OFF) {
            return new EmailAuthEvaluationDto(status: EmailAuthEvaluationDto::STATUS_NOT_CHECKED);
        }

        $rawAuthHeaders = $this->collectOrderedAuthResultHeaders($email);
        if ($rawAuthHeaders === []) {
            return new EmailAuthEvaluationDto(
                status:     EmailAuthEvaluationDto::STATUS_MISSING,
                detailNote: 'Kein Authentication-Results-Header vorhanden.',
            );
        }

        $trustedAllowlist = $this->parseTrustedAuthservList($account?->trustedAuthservId);
        $selectedHeader   = null;
        $selectedServId   = null;

        if ($trustedAllowlist !== []) {
            foreach ($rawAuthHeaders as $hdrLine) {
                $servId = $this->extractAuthservId($hdrLine);
                if ($servId !== null && $this->matchesTrustedAuthserv($servId, $trustedAllowlist)) {
                    $selectedHeader = $hdrLine;
                    $selectedServId = $servId;
                    break;
                }
            }

            if ($selectedHeader === null) {
                return new EmailAuthEvaluationDto(
                    status:     EmailAuthEvaluationDto::STATUS_UNTRUSTED_SERV,
                    detailNote: 'Kein Authentication-Results-Header stammt von einer vertrauenswürdigen Authserv-ID.',
                );
            }
        } else {
            // Ohne feste Authserv-ID ausschließlich den ersten (obersten) Header auswerten.
            $selectedHeader = $rawAuthHeaders[0];
            $selectedServId = $this->extractAuthservId($selectedHeader);
        }

        return $this->parseAndEvaluateHeader($selectedHeader, $selectedServId, $email->fromEmail);
    }

    /**
     * @return list<string>
     */
    private function collectOrderedAuthResultHeaders(InboundEmailDto $email): array
    {
        if (!empty($email->headerLines['authentication-results']) && is_array($email->headerLines['authentication-results'])) {
            $list = [];
            foreach ($email->headerLines['authentication-results'] as $line) {
                $clean = trim((string) $line);
                if ($clean !== '') {
                    $list[] = $clean;
                }
            }
            if ($list !== []) {
                return $list;
            }
        }

        foreach ($email->headers as $k => $v) {
            if (strtolower(trim((string) $k)) === 'authentication-results' && trim((string) $v) !== '') {
                return [trim((string) $v)];
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function parseTrustedAuthservList(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $items = [];
        foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $part) {
            $clean = strtolower(trim($part));
            if ($clean !== '') {
                $items[] = $clean;
            }
        }

        return array_values(array_unique($items));
    }

    private function extractAuthservId(string $headerLine): ?string
    {
        $clean = $this->stripRfcComments($headerLine);
        $parts = explode(';', $clean, 2);
        $first = trim($parts[0]);
        if ($first === '' || str_contains($first, '=')) {
            return null;
        }

        // Optionale AuthRes-Versionsnummer (z. B. "mx.corp.de 1") abtrennen
        $tokens = preg_split('/\s+/', $first) ?: [];
        $servId = strtolower(trim((string) ($tokens[0] ?? '')));
        return $servId !== '' ? $servId : null;
    }

    /**
     * @param list<string> $trustedAllowlist
     */
    private function matchesTrustedAuthserv(string $servId, array $trustedAllowlist): bool
    {
        $servLower = strtolower($servId);
        foreach ($trustedAllowlist as $allowed) {
            if ($servLower === $allowed) {
                return true;
            }
        }
        return false;
    }

    private function parseAndEvaluateHeader(string $headerLine, ?string $authservId, string $fromEmail): EmailAuthEvaluationDto
    {
        $clean      = $this->stripRfcComments($headerLine);
        $segments   = explode(';', $clean);
        $fromDomain = $this->extractDomainFromEmail($fromEmail);

        $dmarcResult = null;
        $dmarcDomain = null;
        $dkimPassAligned = false;
        $dkimFailed      = false;
        $dkimResult      = null;
        $spfResult       = null;
        $spfPassAligned  = false;
        $spfFailed       = false;

        foreach (array_slice($segments, 1) as $segment) {
            $seg = trim($segment);
            if ($seg === '' || strtolower($seg) === 'none') {
                continue;
            }

            if (preg_match('/^dmarc=([a-z]+)/i', $seg, $m) === 1) {
                $res = strtolower($m[1]);
                $dmarcResult = $res;
                if (preg_match('/\bheader\.from=([^\s;]+)/i', $seg, $dm) === 1) {
                    $dmarcDomain = $this->normalizeDomainToken($dm[1]);
                }
            } elseif (preg_match('/^dkim=([a-z]+)/i', $seg, $m) === 1) {
                $res = strtolower($m[1]);
                $dkimResult = $res;
                $sigDomain = null;
                if (preg_match('/\bheader\.d=([^\s;]+)/i', $seg, $dm) === 1) {
                    $sigDomain = $this->normalizeDomainToken($dm[1]);
                } elseif (preg_match('/\bheader\.i=([^\s;]+)/i', $seg, $im) === 1) {
                    $sigDomain = $this->extractDomainFromEmail(ltrim($im[1], '@'));
                }

                if ($res === 'pass') {
                    if ($fromDomain === null || $sigDomain === null || $this->isDomainAligned($sigDomain, $fromDomain)) {
                        $dkimPassAligned = true;
                    }
                } elseif (in_array($res, ['fail', 'permerror', 'policy'], true)) {
                    $dkimFailed = true;
                }
            } elseif (preg_match('/^spf=([a-z]+)/i', $seg, $m) === 1) {
                $res = strtolower($m[1]);
                $spfResult = $res;
                $spfDomain = null;
                if (preg_match('/\bsmtp\.mailfrom=([^\s;]+)/i', $seg, $sm) === 1) {
                    $spfDomain = str_contains($sm[1], '@')
                        ? $this->extractDomainFromEmail($sm[1])
                        : $this->normalizeDomainToken($sm[1]);
                } elseif (preg_match('/\bheader\.from=([^\s;]+)/i', $seg, $hm) === 1) {
                    $spfDomain = $this->normalizeDomainToken($hm[1]);
                } elseif (preg_match('/\bsmtp\.helo=([^\s;]+)/i', $seg, $hl) === 1) {
                    $spfDomain = $this->normalizeDomainToken($hl[1]);
                }

                if ($res === 'pass') {
                    if ($fromDomain === null || $spfDomain === null || $this->isDomainAligned($spfDomain, $fromDomain)) {
                        $spfPassAligned = true;
                    }
                } elseif (in_array($res, ['fail', 'softfail', 'permerror'], true)) {
                    $spfFailed = true;
                }
            }
        }

        // 1. DMARC-Auswertung hat höchste Aussagekraft (inkl. Forward-Heilung per gültigem DKIM)
        if ($dmarcResult === 'pass' || $dmarcResult === 'bestguesspass') {
            if ($fromDomain === null || $dmarcDomain === null || $this->isDomainAligned($dmarcDomain, $fromDomain)) {
                return new EmailAuthEvaluationDto(
                    status:      EmailAuthEvaluationDto::STATUS_PASS,
                    dmarcResult: $dmarcResult,
                    dkimResult:  $dkimResult,
                    spfResult:   $spfResult,
                    authservId:  $authservId,
                    detailNote:  'DMARC pass' . ($authservId !== null ? " ({$authservId})" : ''),
                );
            }
        }

        if ($dmarcResult !== null && in_array($dmarcResult, ['fail', 'permerror'], true)) {
            return new EmailAuthEvaluationDto(
                status:      EmailAuthEvaluationDto::STATUS_FAIL,
                dmarcResult: $dmarcResult,
                dkimResult:  $dkimResult,
                spfResult:   $spfResult,
                authservId:  $authservId,
                detailNote:  "DMARC {$dmarcResult}" . ($authservId !== null ? " ({$authservId})" : ''),
            );
        }

        // 2. Kein DMARC=fail -> Aligned DKIM=pass oder (ohne expliziten Fail) Aligned SPF=pass akzeptieren
        if ($dkimPassAligned) {
            return new EmailAuthEvaluationDto(
                status:      EmailAuthEvaluationDto::STATUS_PASS,
                dmarcResult: $dmarcResult,
                dkimResult:  $dkimResult,
                spfResult:   $spfResult,
                authservId:  $authservId,
                detailNote:  'DKIM aligned pass' . ($authservId !== null ? " ({$authservId})" : ''),
            );
        }

        if ($spfFailed || $dkimFailed) {
            return new EmailAuthEvaluationDto(
                status:      EmailAuthEvaluationDto::STATUS_FAIL,
                dmarcResult: $dmarcResult,
                dkimResult:  $dkimResult,
                spfResult:   $spfResult,
                authservId:  $authservId,
                detailNote:  sprintf('Mail-Auth fehlgeschlagen (SPF=%s, DKIM=%s)', $spfResult ?? 'none', $dkimResult ?? 'none'),
            );
        }

        if ($spfPassAligned) {
            return new EmailAuthEvaluationDto(
                status:      EmailAuthEvaluationDto::STATUS_PASS,
                dmarcResult: $dmarcResult,
                dkimResult:  $dkimResult,
                spfResult:   $spfResult,
                authservId:  $authservId,
                detailNote:  'SPF aligned pass' . ($authservId !== null ? " ({$authservId})" : ''),
            );
        }

        return new EmailAuthEvaluationDto(
            status:      EmailAuthEvaluationDto::STATUS_MISSING,
            dmarcResult: $dmarcResult,
            dkimResult:  $dkimResult,
            spfResult:   $spfResult,
            authservId:  $authservId,
            detailNote:  sprintf('Keine gültige E-Mail-Authentifizierung (DMARC=%s, DKIM=%s, SPF=%s)', $dmarcResult ?? 'none', $dkimResult ?? 'none', $spfResult ?? 'none'),
        );
    }

    private function stripRfcComments(string $header): string
    {
        return trim((string) preg_replace('/\([^)]*\)/', ' ', $header));
    }

    private function extractDomainFromEmail(string $email): ?string
    {
        $clean = trim($email, " <>\"'\t\r\n");
        $atPos = strrpos($clean, '@');
        if ($atPos === false) {
            return null;
        }
        return $this->normalizeDomainToken(substr($clean, $atPos + 1));
    }

    private function normalizeDomainToken(string $token): ?string
    {
        $clean = strtolower(trim($token, " <>\"'.;\t\r\n"));
        if ($clean === '' || str_contains($clean, '/')) {
            return null;
        }
        return $clean;
    }

    private function isDomainAligned(string $candidateDomain, string $fromDomain): bool
    {
        if ($candidateDomain === $fromDomain) {
            return true;
        }

        // Mindestens 2 Labels beim übergeordneten Domain-Teil verhindern Multi-Label-Public-Suffix-Fehlmatches
        if (substr_count($candidateDomain, '.') >= 1 && str_ends_with($fromDomain, '.' . $candidateDomain)) {
            return true;
        }
        if (substr_count($fromDomain, '.') >= 1 && str_ends_with($candidateDomain, '.' . $fromDomain)) {
            return true;
        }

        return false;
    }
}
