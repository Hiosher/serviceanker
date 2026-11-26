<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\TestMsGraphConnectionDto;
use App\Exceptions\ValidationException;
use App\Services\ImapIngestService;
use App\Services\MailAccountService;
use Throwable;

final readonly class MailAccountApiController
{
    public function __construct(
        private MailAccountService $mailAccountService,
        private ImapIngestService $imapIngestService,
    ) {}

    public function testConnection(Request $request): void
    {
        try {
            $accountIdRaw = $request->input('account_id');
            $accountId    = ($accountIdRaw !== null && $accountIdRaw !== '') ? (int) $accountIdRaw : null;

            $dto = new TestMsGraphConnectionDto(
                tenantId:     trim((string) $request->input('tenant_id', '')),
                clientId:     trim((string) $request->input('client_id', '')),
                clientSecret: trim((string) $request->input('client_secret', '')) ?: null,
                mailboxUpn:   trim((string) $request->input('mailbox_upn', '')) ?: null,
                folder:       trim((string) $request->input('folder', 'Inbox')) ?: 'Inbox',
                accountId:    $accountId,
            );

            $result = $this->mailAccountService->testMsGraphConnection($dto);
            Response::jsonSuccess($result);
        } catch (Throwable $e) {
            Response::jsonError($e->getMessage(), 422);
        }
    }

    public function sendTest(Request $request): void
    {
        $id             = (int) $request->param('id');
        $recipientEmail = trim((string) $request->input('recipient_email', ''));
        $userId         = (int) (Session::get('user_id') ?? 1);

        if ($id <= 0) {
            Response::jsonError('Ungültige Account-ID.', 400);
        }

        if ($recipientEmail === '') {
            Response::jsonError('Bitte eine Ziel-E-Mail-Adresse für den Testversand angeben.', 422);
        }

        try {
            $result = $this->mailAccountService->sendTestEmail($id, $recipientEmail, $userId);
            Response::jsonSuccess($result);
        } catch (Throwable $e) {
            Response::jsonError($e->getMessage(), 422);
        }
    }

    public function pollNow(Request $request): void
    {
        $id = (int) $request->param('id');
        if ($id <= 0) {
            Response::jsonError('Ungültige Account-ID.', 400);
        }

        $account = $this->mailAccountService->getAccountById($id);
        if ($account === null) {
            Response::jsonError('E-Mail-Konto nicht gefunden.', 404);
        }

        try {
            $stats = $this->imapIngestService->pollAccount($account);
            Response::jsonSuccess([
                'stats'   => $stats,
                'message' => sprintf(
                    'Sofort-Ingest abgeschlossen: %d Mails abgerufen, %d neue Tickets, %d Antworten, %d gefiltert.',
                    $stats['polled'],
                    $stats['created'],
                    $stats['commented'],
                    $stats['suppressed']
                ),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError('Ingest fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }
}
