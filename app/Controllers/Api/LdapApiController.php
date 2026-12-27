<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Crypto;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\DTOs\TestLdapBindDto;
use App\DTOs\TestLdapConnectionDto;
use App\Enums\LdapEncryption;
use App\Repositories\LdapConfigRepository;
use App\Services\Contracts\LdapClientInterface;
use App\Services\LdapSyncService;

final readonly class LdapApiController
{
    public function __construct(
        private LdapClientInterface $ldapClient,
        private LdapConfigRepository $configRepository,
        private LdapSyncService $syncService,
    ) {}

    public function testConnection(Request $request): void
    {
        $existing = $this->configRepository->findConfig();

        $host = trim((string) ($request->input('host') ?? $existing?->host ?? ''));
        if ($host === '') {
            Response::jsonError(Translator::trans('admin_settings.ldap.api.host_required'), 422);
        }

        $encValue = (string) ($request->input('encryption') ?? $existing?->encryption->value ?? 'ldaps');
        $encryption = LdapEncryption::tryFrom($encValue) ?? LdapEncryption::LDAPS;

        $portRaw = $request->input('port');
        $port = ($portRaw !== null && $portRaw !== '') ? (int) $portRaw : ($existing?->port ?? $encryption->defaultPort());

        $verifyCert = $request->has('verify_cert')
            ? $this->parseBoolInput($request->input('verify_cert'), $existing?->verifyCert ?? true)
            : ($existing?->verifyCert ?? true);
        $caCertPath = trim((string) ($request->input('ca_cert_path') ?? $existing?->caCertPath ?? '')) ?: null;

        $dto = new TestLdapConnectionDto(
            host:       $host,
            port:       $port,
            encryption: $encryption,
            verifyCert: $verifyCert,
            caCertPath: $caCertPath,
            timeout:    5
        );

        $result = $this->ldapClient->testConnection($dto);

        if ($result['success']) {
            Response::jsonSuccess($result);
        } else {
            Response::jsonError($result['message'], 400, $result);
        }
    }

    public function testBind(Request $request): void
    {
        $existing = $this->configRepository->findConfig();

        $host = trim((string) ($request->input('host') ?? $existing?->host ?? ''));
        if ($host === '') {
            Response::jsonError(Translator::trans('admin_settings.ldap.api.host_required'), 422);
        }

        $encValue = (string) ($request->input('encryption') ?? $existing?->encryption->value ?? 'ldaps');
        $encryption = LdapEncryption::tryFrom($encValue) ?? LdapEncryption::LDAPS;

        $portRaw = $request->input('port');
        $port = ($portRaw !== null && $portRaw !== '') ? (int) $portRaw : ($existing?->port ?? $encryption->defaultPort());

        $verifyCert = $request->has('verify_cert')
            ? $this->parseBoolInput($request->input('verify_cert'), $existing?->verifyCert ?? true)
            : ($existing?->verifyCert ?? true);
        $caCertPath = trim((string) ($request->input('ca_cert_path') ?? $existing?->caCertPath ?? '')) ?: null;

        $bindDn = trim((string) ($request->input('bind_dn') ?? $existing?->bindDn ?? ''));
        $bindPassword = (string) $request->input('bind_password', '');

        if ($bindPassword === '' && $existing !== null && !empty($existing->bindPasswordEncrypted)) {
            $hostMatches = strcasecmp($host, $existing->host) === 0;
            $portMatches = $port === $existing->port;
            $bindDnMatches = trim($bindDn) === trim((string) ($existing->bindDn ?? ''));
            $caMatches = ($caCertPath ?? '') === ($existing->caCertPath ?? '');
            $encSafe = ($encryption === $existing->encryption)
                || (!$existing->encryption->isSecure() && $encryption->isSecure());
            $verifyCertSafe = !$existing->verifyCert || $verifyCert;
            if (!$hostMatches || !$portMatches || !$bindDnMatches || !$caMatches || !$encSafe || !$verifyCertSafe) {
                Response::jsonError(
                    Translator::trans('admin_settings.ldap.api.bind_reenter_password'),
                    422
                );
            }
            $decrypted = Crypto::decrypt($existing->bindPasswordEncrypted);
            if ($decrypted !== null) {
                $bindPassword = $decrypted;
            }
        }

        if ($bindDn === '' || $bindPassword === '') {
            Response::jsonError(Translator::trans('admin_settings.ldap.api.bind_credentials_required'), 422);
        }

        $dto = new TestLdapBindDto(
            host:         $host,
            port:         $port,
            encryption:   $encryption,
            verifyCert:   $verifyCert,
            caCertPath:   $caCertPath,
            bindDn:       $bindDn,
            bindPassword: $bindPassword,
            timeout:      5
        );

        $result = $this->ldapClient->testBind($dto);

        if ($result['success']) {
            Response::jsonSuccess($result);
        } else {
            Response::jsonError($result['message'], 400, $result);
        }
    }

    public function testQuery(Request $request): void
    {
        $username = trim((string) $request->input('username', ''));
        if ($username === '') {
            Response::jsonError(Translator::trans('admin_settings.ldap.api.test_username_required'), 422);
        }

        $config = $this->configRepository->findConfig();
        if ($config === null) {
            Response::jsonError(Translator::trans('admin_settings.ldap.api.save_base_first'), 400);
        }

        $record = $this->ldapClient->findUserByUsername($config, $username);
        if ($record === null) {
            Response::jsonError(Translator::trans('admin_settings.ldap.api.user_not_found', ['username' => $username]), 404);
        }

        Response::jsonSuccess([
            'user' => [
                'guid'        => $record->guid,
                'dn'          => $record->dn,
                'username'    => $record->username,
                'email'       => $record->email,
                'first_name'  => $record->firstName,
                'last_name'   => $record->lastName,
                'full_name'   => $record->fullName(),
                'department'  => $record->department,
                'phone'       => $record->phone,
                'groups'      => $record->groups,
                'is_active'   => $record->isActive,
            ],
        ]);
    }

    public function browseGroups(Request $request): void
    {
        $config = $this->configRepository->findConfig();
        if ($config === null) {
            Response::jsonError(Translator::trans('admin_settings.ldap.api.no_config'), 400);
        }

        $q = trim((string) $request->input('q', ''));
        $filter = null;
        if ($q !== '') {
            $escapedQ = strtr($q, [
                '\\' => '\5c',
                '*'  => '\2a',
                '('  => '\28',
                ')'  => '\29',
                "\0" => '\00',
            ]);
            $filter = "(&(objectClass=group)(cn=*{$escapedQ}*))";
        }

        $groups = $this->ldapClient->searchGroups($config, $filter);
        Response::jsonSuccess(['groups' => $groups]);
    }

    public function syncNow(Request $request): void
    {
        $actorUserId = Session::userId();
        $result = $this->syncService->sync($actorUserId, $request->ip(), $request->userAgent());

        Response::jsonSuccess([
            'status'           => $result->status->value,
            'status_label'     => $result->status->label(),
            'badge_class'      => $result->status->badgeClass(),
            'users_imported'   => $result->usersImported,
            'users_updated'    => $result->usersUpdated,
            'users_deactivated'=> $result->usersDeactivated,
            'users_skipped'    => $result->usersSkipped,
            'duration_seconds' => $result->durationSeconds,
            'errors'           => $result->errors,
            'warnings'         => $result->warnings,
            'synced_at'        => $result->syncedAt?->format('Y-m-d H:i:s'),
        ]);
    }

    private function parseBoolInput(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        return $parsed ?? $default;
    }
}
