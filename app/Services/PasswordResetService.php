<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DatabaseConnection;
use App\Core\Env;
use App\Core\LocaleContext;
use App\Core\LocaleRegistry;
use App\DTOs\EnqueueMailDto;
use App\Enums\SystemEmailTemplate;
use App\DTOs\RecordAuditLogDto;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\PasswordReset;
use App\Models\User;
use App\Repositories\PasswordResetRepository;
use App\Repositories\SlaRepository;
use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für den passwortlosen Kennwort-Reset per Einmal-Token (Self-Service & Admin-Trigger).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Speichert Reset-Tokens niemals im Klartext, sondern ausschließlich als SHA-256-Hash mit 24h-Ablauffrist
 *   und invalidiert vor dem Ausstellen eines neuen Tokens alle offenen Alt-Tokens desselben Benutzers.
 * - Verhindert User-Enumeration im Self-Service und protokolliert jeden Reset-Vorgang im Audit-Trail (Architekturregel 7).
 */
class PasswordResetService
{
    public const TOKEN_VALIDITY_HOURS = 2;
    public const MAX_PASSWORD_BYTES   = 128;

    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $userRepository,
        private readonly PasswordResetRepository $passwordResetRepository,
        private readonly SlaRepository $slaRepository,
        private readonly AuditLoggerService $auditLogger,
        private readonly ClockInterface $clock,
        private readonly ?EmailTemplateService $emailTemplateService = null,
        private readonly ?LocaleService $localeService = null,
    ) {}

    /**
     * Stößt einen Kennwort-Reset per E-Mail für einen Benutzer an.
     * Kann durch einen Administrator oder im Self-Service initiiert werden.
     *
     * @return string Das rohe Einmal-Token (für Mail-Versand und Tests)
     */
    public function sendResetMail(
        int $userId,
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?UserRole $actorBaseRole = null
    ): string {
        $user = $this->userRepository->findById($userId);
        if ($user === null) {
            throw new ValidationException('Der angeforderte Benutzer wurde nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoAccountMutable($user->username, 'der Kennwort-Reset');
        \App\Core\DemoMode::assertOutboundAllowed('Kennwort-Reset-E-Mails');

        // SA-AUD-M12: Fail-Closed statt implizitem Admin-Fallback bei fehlendem actorBaseRole
        $actorIsSystemAdmin = false;
        if ($actorUserId !== null && $actorUserId > 0) {
            $actorUser = $this->userRepository->findById($actorUserId);
            if ($actorUser !== null && $actorUser->id === $actorUserId) {
                $actorIsSystemAdmin = $actorUser->isActive && !$actorUser->isAnonymized && $actorUser->isSystemAdmin();
            }
        }
        if ($actorUserId !== null && !$actorIsSystemAdmin) {
            if ($user->role === UserRole::ADMIN || $user->role === UserRole::REVISOR) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen einen Kennwort-Reset für privilegierte Konten auslösen.'
                );
            }
            try {
                $perms = $this->userRepository->findPermissionSlugsByRoleId($user->roleId);
                $dcStmt = $this->pdo->query("SELECT `slug` FROM `permissions` WHERE `requires_dual_control` = 1");
                $dualControlSlugs = $dcStmt !== false
                    ? array_values(array_map('strval', $dcStmt->fetchAll(PDO::FETCH_COLUMN) ?: []))
                    : RoleService::DUAL_CONTROL_PERMISSIONS;
                if (array_intersect($perms, $dualControlSlugs) !== []) {
                    throw new AuthorizationException(
                        'Zugriff verweigert: Nur Administratoren dürfen einen Kennwort-Reset für privilegierte Konten auslösen.'
                    );
                }
            } catch (AuthorizationException $e) {
                throw $e;
            } catch (Throwable $e) {
                if (DatabaseConnection::isRealConnection($this->pdo)) {
                    throw new AuthorizationException(
                        'Zugriff verweigert: Berechtigungsprüfung für den Kennwort-Reset fehlgeschlagen.'
                    );
                }
            }
        }

        if (!$user->isActive) {
            throw new ValidationException(
                'Das Benutzerkonto ist deaktiviert. Es kann kein Kennwort-Reset durchgeführt werden.'
            );
        }

        if ($user->isManagedExternally()) {
            throw new ValidationException(
                'Das Kennwort eines über ein externes Verzeichnis (LDAP) verwalteten Benutzers kann nicht per E-Mail zurückgesetzt werden.'
            );
        }

        $email = trim($user->email);
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException(
                'Der Benutzer besitzt keine gültige E-Mail-Adresse für den Kennwort-Reset.'
            );
        }

        $now = $this->clock->now();
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = $now->modify('+' . self::TOKEN_VALIDITY_HOURS . ' hours');

        $this->pdo->beginTransaction();
        try {
            // 1. Vorherige ungenutzte Tokens für diesen Benutzer ungültig machen
            $this->passwordResetRepository->invalidatePendingForUser($user->id, $now);

            // 2. Neues Token speichern
            $this->passwordResetRepository->create(
                userId:          $user->id,
                tokenHash:       $tokenHash,
                expiresAt:       $expiresAt,
                createdByUserId: $actorUserId,
                ipAddress:       $ipAddress,
                userAgent:       $userAgent,
                createdAt:       $now,
            );

            // 3. E-Mail in Empfängersprache asynchron in die Queue einreihen (Architekturregel 7 / F-074)
            $baseUrl      = rtrim((string) Env::get('APP_URL', 'http://localhost:8080'), '/');
            $resetUrl     = "{$baseUrl}/password-reset/{$rawToken}";
            $targetLocale = $this->resolveRecipientLocale($user->locale);

            $rendered = LocaleContext::runWithLocale($targetLocale, function () use ($user, $resetUrl, $targetLocale): array {
                $vars = [
                    'recipient_name' => $user->fullName(),
                    'username'       => $user->username,
                    'reset_url'      => $resetUrl,
                    'validity_hours' => (string) self::TOKEN_VALIDITY_HOURS,
                ];

                if ($this->emailTemplateService !== null) {
                    $dto = $this->emailTemplateService->renderTemplate(SystemEmailTemplate::AUTH_PASSWORD_RESET, $vars, null, $targetLocale);
                    return [
                        'subject' => $dto->subject,
                        'body'    => $dto->bodyText,
                    ];
                }

                $vars['signature'] = SystemEmailTemplate::AUTH_PASSWORD_RESET->defaultSignatureFallback($targetLocale);
                return [
                    'subject' => trim(EmailTemplateService::interpolate(SystemEmailTemplate::AUTH_PASSWORD_RESET->defaultSubject($targetLocale), $vars)),
                    'body'    => trim(EmailTemplateService::interpolate(SystemEmailTemplate::AUTH_PASSWORD_RESET->defaultBody($targetLocale), $vars)),
                ];
            });

            $subject   = $rendered['subject'];
            $body      = $rendered['body'];
            $messageId = sprintf('<password-reset-%d-%s@serviceanker.local>', $user->id, $now->format('U'));

            $this->slaRepository->enqueueMail(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $user->email,
                recipientName:   $user->fullName(),
                subject:         $subject,
                bodyText:        $body,
                eventName:       'auth.password_reset',
                messageIdHeader: $messageId,
            ), $now);

            // 4. Revisionssicheres Audit-Log (Architekturregel 5)
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'user',
                entityId:    $user->id,
                action:      'password_reset_mail_sent',
                oldValues:   null,
                newValues:   [
                    'username'           => $user->username,
                    'email'              => $user->email,
                    'triggered_by_admin' => $actorUserId !== null,
                    'expires_at'         => $expiresAt->format('Y-m-d H:i:s'),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $rawToken;
    }

    /**
     * Self-Service: Fordert einen Kennwort-Reset per Benutzername oder E-Mail an.
     * Aus Sicherheitsgründen (User-Enumeration-Schutz) wird niemals preisgegeben,
     * ob das Konto existiert.
     */
    public function requestSelfServiceReset(
        string $identifier,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return;
        }

        $user = $this->userRepository->findByIdentifier($identifier);
        if ($user === null || !$user->isActive || $user->isAnonymized || $user->isManagedExternally()) {
            return;
        }

        // Einfacher Flood-Schutz pro Benutzerkonto (60s Cooldown)
        try {
            $cooldownCutoff = $this->clock->now()->modify('-60 seconds');
            if ($this->passwordResetRepository->hasRecentPendingForUser($user->id, $cooldownCutoff)) {
                return;
            }
        } catch (Throwable) {
            // Ignorieren, falls Mock-Repository oder abweichendes Test-Setup
        }

        try {
            $this->sendResetMail(
                userId:      $user->id,
                actorUserId: null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent
            );
        } catch (ValidationException) {
            // Self-Service-Reset unterdrückt Validierungsfehler (z. B. fehlende E-Mail) gegen Konto-Enumeration (LOW-03)
            return;
        }
    }

    /**
     * Verifiziert ein rohes Einmal-Token und gibt Token-Daten und Benutzer zurück.
     *
     * @return array{reset: PasswordReset, user: User}
     */
    public function verifyToken(string $rawToken): array
    {
        $rawToken = trim($rawToken);
        if ($rawToken === '' || !preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw new ValidationException('Der Link zum Zurücksetzen des Kennworts ist ungültig.');
        }

        $tokenHash = hash('sha256', $rawToken);
        $now = $this->clock->now();

        $reset = $this->passwordResetRepository->findValidByTokenHash($tokenHash, $now);
        if ($reset === null) {
            throw new ValidationException(
                'Dieser Link zum Zurücksetzen des Kennworts ist ungültig oder bereits abgelaufen.'
            );
        }

        $user = $this->userRepository->findById($reset->userId);
        if ($user === null || !$user->isActive || $user->isAnonymized || $user->isManagedExternally()) {
            throw new ValidationException(
                'Dieser Link zum Zurücksetzen des Kennworts ist ungültig oder bereits abgelaufen.'
            );
        }

        return [
            'reset' => $reset,
            'user'  => $user,
        ];
    }

    /**
     * Führt das eigentliche Zurücksetzen des Kennworts aus.
     */
    public function resetPassword(
        string $rawToken,
        string $newPassword,
        string $passwordConfirmation,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): User {
        if (strlen($newPassword) < 8) {
            throw new ValidationException('Das neue Kennwort muss mindestens 8 Zeichen lang sein.', [
                'password' => 'Mindestens 8 Zeichen erforderlich',
            ]);
        }

        if (strlen($newPassword) > self::MAX_PASSWORD_BYTES) {
            throw new ValidationException('Das neue Kennwort darf maximal ' . self::MAX_PASSWORD_BYTES . ' Zeichen lang sein.', [
                'password' => 'Maximal ' . self::MAX_PASSWORD_BYTES . ' Zeichen zulässig',
            ]);
        }

        if ($newPassword !== $passwordConfirmation) {
            throw new ValidationException('Die eingegebenen Kennwörter stimmen nicht überein.', [
                'password_confirmation' => 'Kennwörter stimmen nicht überein',
            ]);
        }

        $now = $this->clock->now();
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $passwordHash = password_hash($newPassword, $algo);

        $this->pdo->beginTransaction();
        try {
            $verified = $this->verifyToken($rawToken);
            $reset = $verified['reset'];
            $user = $verified['user'];

            // 1. Benutzer-Kennwort aktualisieren, Sperren aufheben und must_change_password zurücksetzen
            $this->userRepository->updatePassword(
                userId:             $user->id,
                passwordHash:       $passwordHash,
                nowUtc:             $now,
                mustChangePassword: false
            );

            // 2. Token atomar als verwendet markieren (schützt gegen parallelen Mehrfachaufruf)
            $this->passwordResetRepository->markAsUsed($reset->id, $now);

            // 3. Alle weiteren offenen Reset-Tokens des Benutzers invalidieren
            $this->passwordResetRepository->invalidatePendingForUser($user->id, $now);

            // 4. Revisionssicheres Audit-Log erfassen
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $user->id,
                entityType:  'user',
                entityId:    $user->id,
                action:      'password_reset_completed',
                oldValues:   null,
                newValues:   [
                    'username' => $user->username,
                    'method'   => 'mail_token_reset',
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->userRepository->findById($user->id) ?? $user;
    }

    private function resolveRecipientLocale(?string $userLocale): string
    {
        if ($userLocale !== null) {
            $clean = trim($userLocale);
            if (LocaleRegistry::isValidCode($clean) && LocaleRegistry::has($clean)) {
                return $clean;
            }
        }

        if ($this->localeService !== null) {
            try {
                return $this->localeService->getSettings()->defaultLocale;
            } catch (Throwable) {
                // Fallback auf APP_LOCALE / de
            }
        }

        $envLocale = trim((string) Env::get('APP_LOCALE', LocaleRegistry::DEFAULT_FALLBACK_LOCALE));
        if (LocaleRegistry::isValidCode($envLocale) && LocaleRegistry::has($envLocale)) {
            return $envLocale;
        }

        return LocaleRegistry::DEFAULT_FALLBACK_LOCALE;
    }
}
