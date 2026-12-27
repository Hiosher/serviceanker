<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\GdprAnonymizationRequestDto;
use App\DTOs\GdprAnonymizationResultDto;
use App\DTOs\RecordAuditLogDto;
use App\Repositories\ReportingRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für die DSGVO-konforme Datenbereinigung und Pseudonymisierung (Art. 17 DSGVO, F-010).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Ermittelt anhand einer konfigurierbaren Aufbewahrungsfrist (`retentionDays`) inaktive Benutzer,
 *   abgeschlossene Alt-Tickets sowie deren physische Dateianhänge.
 * - Unterstützt einen zerstörungsfreien Simulationsmodus (`dryRun = true`) zur Vorabkontrolle.
 * - Führt im Produktivlauf die Pseudonymisierung von Personenstammdaten, das Scrubbing von Ticket-/Kommentartexten
 *   sowie die physische Dateilöschung durch und protokolliert das Ergebnis sowohl in `gdpr_cleanup_logs`
 *   als auch im unveränderlichen Audit-Trail.
 */
final readonly class GdprAnonymizerService
{
    public function __construct(
        private PDO $pdo,
        private ReportingRepository $reportingRepository,
        private AttachmentService $attachmentService,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
    ) {}

    public function runCleanup(GdprAnonymizationRequestDto $dto): GdprAnonymizationResultDto
    {
        $now = $this->clock->now();
        $cutoffDate = $now->modify("-{$dto->retentionDays} days");

        $logs = [];
        $logs[] = sprintf(
            'DSGVO-Lauf gestartet (Aufbewahrungsfrist: %d Tage, Stichtag: %s UTC)',
            $dto->retentionDays,
            $cutoffDate->format('Y-m-d H:i:s')
        );

        $usersToAnonymize = $this->reportingRepository->findUsersForAnonymization($cutoffDate);
        $ticketsToScrub   = $this->reportingRepository->findClosedTicketIdsOlderThan($cutoffDate);
        $attachmentsDel   = $this->reportingRepository->findAttachmentsForDeletion($cutoffDate);

        if ($dto->dryRun) {
            $logs[] = sprintf(
                '[DRY-RUN] Es würden %d Benutzer, %d Tickets und %d Dateianhänge bereinigt.',
                count($usersToAnonymize),
                count($ticketsToScrub),
                count($attachmentsDel)
            );

            return new GdprAnonymizationResultDto(
                usersAnonymized:    count($usersToAnonymize),
                ticketsScrubbed:    count($ticketsToScrub),
                commentsScrubbed:   count($ticketsToScrub),
                attachmentsDeleted: count($attachmentsDel),
                success:            true,
                logMessages:        $logs,
            );
        }

        $usersCount       = 0;
        $ticketsCount     = 0;
        $attachmentsCount = 0;
        $filesToDelete    = [];

        $this->pdo->beginTransaction();
        try {
            // 1. Inaktive Benutzer pseudonymisieren
            foreach ($usersToAnonymize as $u) {
                $this->reportingRepository->anonymizeUser((int) $u['id']);
                $usersCount++;
            }

            // 2. Ticket-Inhalte & Kommentare scrubben
            foreach ($ticketsToScrub as $tId) {
                $this->reportingRepository->scrubTicketDetails((int) $tId);
                $ticketsCount++;
            }

            // 3. Anhangsdatensätze in DB löschen (physische Dateien erst NACH Commit entfernen)
            foreach ($attachmentsDel as $att) {
                $this->reportingRepository->deleteAttachmentRecord((int) $att['id']);
                if (!empty($att['stored_uuid_filename'])) {
                    $filesToDelete[] = (string) $att['stored_uuid_filename'];
                }
                $attachmentsCount++;
            }

            // 4. Protokolleintrag & Audit-Log
            $details = sprintf(
                'Benutzer: %d, Tickets: %d, Anhänge: %d (Stichtag: %s UTC)',
                $usersCount,
                $ticketsCount,
                $attachmentsCount,
                $cutoffDate->format('Y-m-d')
            );

            $this->reportingRepository->insertGdprCleanupLog(
                retentionDays:      $dto->retentionDays,
                usersAnonymized:    $usersCount,
                ticketsScrubbed:    $ticketsCount,
                commentsScrubbed:   $ticketsCount,
                attachmentsDeleted: $attachmentsCount,
                status:             'completed',
                details:            $details,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->triggeredByUserId,
                entityType:  'system',
                entityId:    0,
                action:      'gdpr_cleanup_completed',
                oldValues:   null,
                newValues:   [
                    'users_anonymized'    => $usersCount,
                    'tickets_scrubbed'    => $ticketsCount,
                    'attachments_deleted' => $attachmentsCount,
                    'retention_days'      => $dto->retentionDays,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();

            // Physische Dateilöschung erst nach erfolgreichem DB-Commit ausführen
            foreach ($filesToDelete as $storedFilename) {
                try {
                    $this->attachmentService->deletePhysicalFile($storedFilename);
                } catch (Throwable) {
                    // Physischer Bereinigungsfehler darf bereits committeten DSGVO-Lauf nicht mehr rückgängig machen
                }
            }

            $logs[] = "DSGVO-Bereinigung erfolgreich abgeschlossen: {$details}";

            return new GdprAnonymizationResultDto(
                usersAnonymized:    $usersCount,
                ticketsScrubbed:    $ticketsCount,
                commentsScrubbed:   $ticketsCount,
                attachmentsDeleted: $attachmentsCount,
                success:            true,
                logMessages:        $logs,
            );
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            try {
                $this->reportingRepository->insertGdprCleanupLog(
                    retentionDays:      $dto->retentionDays,
                    usersAnonymized:    0,
                    ticketsScrubbed:    0,
                    commentsScrubbed:   0,
                    attachmentsDeleted: 0,
                    status:             'failed',
                    details:            'Fehler beim Bereinigungslauf: ' . $e->getMessage(),
                );
            } catch (Throwable) {
                // Logging-Fehler im Fehlerpfad ignorieren
            }

            $logs[] = 'FEHLER: ' . $e->getMessage();

            return new GdprAnonymizationResultDto(
                usersAnonymized:    $usersCount,
                ticketsScrubbed:    $ticketsCount,
                commentsScrubbed:   $ticketsCount,
                attachmentsDeleted: $attachmentsCount,
                success:            false,
                logMessages:        $logs,
            );
        }
    }

    /**
     * @return list<\App\Models\GdprCleanupLog>
     */
    public function getRecentCleanupLogs(int $limit = 20): array
    {
        return $this->reportingRepository->findRecentGdprLogs($limit);
    }
}
