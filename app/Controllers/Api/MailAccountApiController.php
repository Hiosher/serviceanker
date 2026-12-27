<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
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
        $rawUserId      = (int) (Session::get('user_id') ?? 0);
        $userId         = $rawUserId > 0 ? $rawUserId : null;

        if ($id <= 0) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_invalid_account_id'), 400);
        }

        if ($recipientEmail === '') {
            Response::jsonError(Translator::trans('emails.admin.messages.api_recipient_required'), 422);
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
            Response::jsonError(Translator::trans('emails.admin.messages.api_invalid_account_id'), 400);
        }

        $account = $this->mailAccountService->getAccountById($id);
        if ($account === null) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_account_not_found'), 404);
        }

        try {
            $stats = $this->imapIngestService->pollAccount($account);
            Response::jsonSuccess([
                'stats'   => $stats,
                'message' => Translator::trans('emails.admin.messages.api_poll_completed', [
                    'polled'     => $stats['polled'],
                    'created'    => $stats['created'],
                    'commented'  => $stats['commented'],
                    'suppressed' => $stats['suppressed'],
                ]),
            ]);
        } catch (ValidationException $e) {
            Response::jsonError($e->getMessage(), 422);
        } catch (Throwable $e) {
            Response::jsonError(Translator::trans('emails.admin.messages.api_ingest_failed', ['message' => $e->getMessage()]), 500);
        }
    }
}
