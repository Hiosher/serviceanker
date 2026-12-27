<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveOidcConfigDto;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Repositories\OidcConfigRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\OidcAuthService;
use App\Services\RoleService;
use App\Services\TotpService;
use PDO;
use Throwable;

final readonly class OidcSecurityController
{
    public function __construct(
        private OidcConfigRepository $oidcConfigRepository,
        private RoleRepository $roleRepository,
        private UserRepository $userRepository,
        private OidcAuthService $oidcAuthService,
        private TotpService $totpService,
        private AuditLoggerService $auditLogger,
        private ?PermissionRepository $permissionRepository = null,
        private ?PDO $pdo = null,
    ) {}

    public function index(Request $request): void
    {
        $config = $this->oidcConfigRepository->get();
        $roles  = $this->roleRepository->findAll();
        $appUrl = rtrim((string) Env::get('APP_URL', ''), '/');
        $redirectUri = ($appUrl !== '' && preg_match('#^https?://#i', $appUrl) === 1)
            ? $appUrl . '/auth/oidc/callback'
            : $request->scheme() . '://' . $request->host() . '/auth/oidc/callback';

        View::render('admin/security/sso', [
            'pageTitle'   => Translator::trans('admin_settings.sso.page_title'),
            'config'      => $config,
            'roles'       => $roles,
            'redirectUri' => $redirectUri,
        ]);
    }

    public function save(Request $request): void
    {
        $providerName = trim((string) $request->input('provider_name', 'Enterprise SSO'));
        $isEnabled    = (bool) $request->input('is_enabled', false);
        $discoveryUrl = trim((string) $request->input('discovery_url', ''));
        $clientId     = trim((string) $request->input('client_id', ''));
        $clientSecret = (string) $request->input('client_secret', '');
        $scopes       = trim((string) $request->input('scopes', 'openid profile email'));
        $defaultRoleId = (int) $request->input('default_role_id', 0);

        $claimMapping = [
            'email'      => trim((string) $request->input('claim_email', 'email')),
            'first_name' => trim((string) $request->input('claim_first_name', 'given_name')),
            'last_name'  => trim((string) $request->input('claim_last_name', 'family_name')),
            'roles'      => trim((string) $request->input('claim_roles', 'roles')),
            'groups'     => trim((string) $request->input('claim_groups', 'groups')),
        ];

        $enforceMfaRoles = (array) $request->input('enforce_mfa_roles', []);
        $enforceMfaRoles = array_values(array_filter($enforceMfaRoles, fn($r) => is_string($r) && $r !== ''));

        if ($providerName === '') {
            $providerName = 'Enterprise SSO';
        }

        if ($isEnabled && ($discoveryUrl === '' || $clientId === '')) {
            Session::flash('error', Translator::trans('admin_settings.sso.flash.discovery_client_required'));
            Response::redirect('/admin/security/sso');
        }

        if ($discoveryUrl !== '') {
            try {
                \App\Core\UrlSafetyValidator::assertSafeOutgoingUrl($discoveryUrl, allowPrivate: false, resolveDns: false, contextLabel: 'OIDC Discovery-URL');
            } catch (Throwable $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect('/admin/security/sso');
            }
        }

        $existing = $this->oidcConfigRepository->get();

        // Anti-Credential-Rebinding: Wenn das bestehende Client-Secret wiederverwendet wird,
        // dürfen Discovery-Endpoint (Host/Port), TLS-Schema (kein HTTPS->HTTP-Downgrade) oder Client-ID nicht wechseln.
        if ($clientSecret === '' && $existing !== null && $existing->clientSecretEncrypted !== '') {
            if (!$this->isOidcSecretReuseSafe($existing->discoveryUrl, $existing->clientId, $discoveryUrl, $clientId)) {
                Session::flash('error', Translator::trans('admin_settings.sso.flash.secret_reenter_required'));
                Response::redirect('/admin/security/sso');
            }
        }

        $encryptedSecret = null;
        if ($clientSecret !== '') {
            $encryptedSecret = Crypto::encrypt($clientSecret);
        }

        $effectiveDefaultRoleId = $defaultRoleId > 0 ? $defaultRoleId : 1;
        $defaultRole = $this->roleRepository->findById($effectiveDefaultRoleId);
        if ($defaultRole === null) {
            Session::flash('error', Translator::trans('admin_settings.sso.flash.default_role_not_found'));
            Response::redirect('/admin/security/sso');
        }
        $dualControlSlugs = RoleService::DUAL_CONTROL_PERMISSIONS;
        if ($this->permissionRepository !== null) {
            $dbDual = $this->permissionRepository->findDualControlSlugs();
            if ($dbDual !== []) {
                $dualControlSlugs = $dbDual;
            }
        }
        $defaultRolePerms = $this->roleRepository->findPermissionSlugsByRoleId($defaultRole->id);
        if (
            $defaultRole->baseRole === UserRole::ADMIN
            || $defaultRole->baseRole === UserRole::REVISOR
            || in_array($defaultRole->slug, ['admin', 'revisor'], true)
            || array_intersect($defaultRolePerms, $dualControlSlugs) !== []
        ) {
            Session::flash('error', Translator::trans('admin_settings.sso.flash.privileged_default_role'));
            Response::redirect('/admin/security/sso');
        }

        $userId = (int) Session::get('user_id', 0);

        $dto = new SaveOidcConfigDto(
            providerName:     $providerName,
            isEnabled:        $isEnabled,
            discoveryUrl:     $discoveryUrl,
            clientId:         $clientId,
            clientSecret:     $clientSecret !== '' ? $clientSecret : null,
            scopes:           $scopes !== '' ? $scopes : 'openid profile email',
            claimMapping:     $claimMapping,
            defaultRoleId:    $effectiveDefaultRoleId,
            enforceMfaRoles:  $enforceMfaRoles,
            actorUserId:      $userId,
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
        );

        try {
            $pdo = $this->pdo;
            if ($pdo === null) {
                try {
                    $pdo = Database::getConnection();
                } catch (Throwable) {
                    $pdo = null;
                }
            }
            $startedTx = ($pdo !== null && !$pdo->inTransaction());
            if ($startedTx) {
                $pdo->beginTransaction();
            }

            try {
                $saved = $this->oidcConfigRepository->save($dto, $encryptedSecret);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $userId,
                    entityType:  'security',
                    entityId:    $saved->id,
                    action:      'oidc_config_updated',
                    oldValues:   null,
                    newValues:   [
                        'provider_name'     => $saved->providerName,
                        'is_enabled'        => $saved->isEnabled,
                        'discovery_url'     => $saved->discoveryUrl,
                        'default_role_id'   => $saved->defaultRoleId,
                        'enforce_mfa_roles' => $saved->enforceMfaRoles,
                    ],
                    ipAddress:   $request->ip(),
                    userAgent:   $request->userAgent(),
                ));

                if ($startedTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
            } catch (Throwable $inner) {
                if ($startedTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $inner;
            }

            Session::flash('success', Translator::trans('admin_settings.sso.flash.saved'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.sso.flash.save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/security/sso');
    }

    public function testConnection(Request $request): void
    {
        $discoveryUrl = trim((string) $request->input('discovery_url', ''));
        if ($discoveryUrl === '') {
            $config = $this->oidcConfigRepository->get();
            $discoveryUrl = $config?->discoveryUrl ?? '';
        }

        $result = $this->oidcAuthService->testConnection($discoveryUrl);

        Response::json($result);
    }

    public function resetUserMfa(Request $request): void
    {
        $targetUserId = (int) $request->param('id', 0);
        $adminUserId  = (int) Session::get('user_id', 0);

        if ($adminUserId <= 0) {
            Session::flash('error', Translator::trans('admin_settings.sso.flash.invalid_user_id'));
            Response::redirect('/admin/users');
        }

        if ($targetUserId <= 0) {
            Session::flash('error', Translator::trans('admin_settings.sso.flash.invalid_user_id'));
            Response::redirect('/admin/users');
        }

        $user = $this->userRepository->findById($targetUserId);
        if ($user === null) {
            Session::flash('error', Translator::trans('admin_settings.sso.flash.user_not_found'));
            Response::redirect('/admin/users');
        }

        try {
            $this->totpService->resetTotpByAdmin(
                targetUserId: $targetUserId,
                adminUserId:  $adminUserId,
                ipAddress:    $request->ip(),
                userAgent:    $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin_settings.sso.flash.mfa_reset_success', ['username' => $user->username]));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.sso.flash.mfa_reset_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/users');
    }

    private function isOidcSecretReuseSafe(
        string $existingDiscoveryUrl,
        string $existingClientId,
        string $newDiscoveryUrl,
        string $newClientId
    ): bool {
        if ($existingClientId !== $newClientId) {
            return false;
        }
        $oldParts = parse_url(trim($existingDiscoveryUrl));
        $newParts = parse_url(trim($newDiscoveryUrl));
        if (!is_array($oldParts) || !is_array($newParts)) {
            return false;
        }
        $oldHost = strtolower((string) ($oldParts['host'] ?? ''));
        $newHost = strtolower((string) ($newParts['host'] ?? ''));
        if ($oldHost === '' || $newHost === '' || $oldHost !== $newHost) {
            return false;
        }
        $oldScheme = strtolower((string) ($oldParts['scheme'] ?? ''));
        $newScheme = strtolower((string) ($newParts['scheme'] ?? ''));
        if ($oldScheme === 'https' && $newScheme !== 'https') {
            return false;
        }
        $oldPort = (int) ($oldParts['port'] ?? ($oldScheme === 'https' ? 443 : 80));
        $newPort = (int) ($newParts['port'] ?? ($newScheme === 'https' ? 443 : 80));
        if ($oldPort !== $newPort) {
            return false;
        }
        $oldPath = rtrim((string) ($oldParts['path'] ?? ''), '/');
        $newPath = rtrim((string) ($newParts['path'] ?? ''), '/');
        return $oldPath === $newPath;
    }
}

