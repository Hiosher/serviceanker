<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use DateTimeImmutable;

final readonly class User
{
    public string $roleSlug;

    public function __construct(
        public int $id,
        public int $roleId,
        public UserRole $role,
        public string $roleName,
        public string $username,
        public string $email,
        public string $passwordHash,
        public string $firstName,
        public string $lastName,
        public ?string $department,
        public ?string $phone,
        public bool $isActive,
        public bool $isAnonymized,
        public ?DateTimeImmutable $anonymizedAt,
        public int $failedLoginAttempts,
        public ?DateTimeImmutable $lockedUntil,
        public ?DateTimeImmutable $lastLoginAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public string $authSource = 'local',
        public bool $mustChangePassword = false,
        public ?DateTimeImmutable $deactivatedAt = null,
        public ?int $deactivatedByUserId = null,
        public ?string $ldapGuid = null,
        public ?string $ldapDn = null,
        public ?DateTimeImmutable $ldapSyncedAt = null,
        public ?string $oidcSub = null,
        public ?string $scimExternalId = null,
        public ?string $totpSecretEncrypted = null,
        public bool $totpEnabled = false,
        public ?string $totpRecoveryCodesHash = null,
        public ?string $locale = null,
        ?string $roleSlug = null,
        public ?int $locationId = null,
        public ?string $locationPath = null,
    ) {
        // Warum: Trennt den echten Rollen-Slug (`roles.slug`) strikt von der Basisrolle (`roles.base_role`),
        // damit benutzerdefinierte Rollen mit `base_role = 'admin'` keine Admin-Wildcard erhalten und
        // rollenbasierte MFA-Pflichten (`enforce_mfa_roles`) exakt auf Custom-Rollen greifen.
        $normalizedSlug = $roleSlug !== null ? strtolower(trim($roleSlug)) : '';
        $this->roleSlug = $normalizedSlug !== '' ? $normalizedSlug : $role->value;
    }

    /**
     * Prüft, ob der Benutzer die eingebaute System-Administrator-Rolle (`roles.slug === 'admin'`) besitzt.
     */
    public function isSystemAdmin(): bool
    {
        return $this->roleSlug === 'admin';
    }

    public function fullName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    public function __get(string $name): mixed
    {
        if ($name === 'displayName') {
            return $this->fullName();
        }
        return null;
    }

    public function isLocked(DateTimeImmutable $nowUtc): bool
    {
        return $this->lockedUntil !== null && $this->lockedUntil > $nowUtc;
    }

    public function isManagedExternally(): bool
    {
        return in_array($this->authSource, ['ldap', 'oidc', 'scim'], true);
    }
}
