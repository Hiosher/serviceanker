<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\PaginationDto;
use App\DTOs\SaveMailAccountDto;
use App\Enums\MailAuthCheckMode;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;
use App\Exceptions\ValidationException;
use App\Repositories\ServiceCenterRepository;
use App\Services\MailAccountService;
use Throwable;

final readonly class MailAccountController
{
    public function __construct(
        private MailAccountService $mailAccountService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function index(Request $request): void
    {
        if ($request->has('legacy')) {
            $allAccounts    = $this->mailAccountService->getAllAccounts();
            $pagedAccounts  = PaginationDto::paginateArray(
                allItems:        $allAccounts,
                request:         $request,
                basePath:        '/admin/mail-accounts',
                queryParams:     ['legacy' => '1'],
                autoModeEnabled: true,
                viewportKey:     'admin_mail_accounts',
            );
            $serviceCenters = $this->serviceCenterRepository?->findAll() ?? [];

            View::render('admin/mail_accounts/index', [
                'pageTitle'      => Translator::trans('emails.admin.accounts_page_title'),
                'accounts'       => $pagedAccounts['items'],
                'pagination'     => $pagedAccounts['pagination'],
                'serviceCenters' => $serviceCenters,
            ]);
            return;
        }

        Response::redirect('/admin/mail?tab=accounts');
    }

    public function create(Request $request): void
    {
        $serviceCenters  = $this->serviceCenterRepository?->findAll() ?? [];
        $rawPrefillEmail = trim((string) $request->input('email', ''));
        $prefillEmail    = ($rawPrefillEmail !== ''
            && preg_match('/[\r\n\0]/', $rawPrefillEmail) !== 1
            && filter_var($rawPrefillEmail, FILTER_VALIDATE_EMAIL) !== false)
            ? strtolower($rawPrefillEmail)
            : '';

        View::render('admin/mail_accounts/form', [
            'pageTitle'      => Translator::trans('emails.admin.account_create_page_title'),
            'account'        => null,
            'serviceCenters' => $serviceCenters,
            'prefillEmail'   => $prefillEmail,
        ]);
    }

    public function store(Request $request): void
    {
        $rawUserId = (int) (Session::get('user_id') ?? 0);
        $userId    = $rawUserId > 0 ? $rawUserId : null;
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        try {
            $dto = $this->extractDtoFromRequest($request);
            $this->mailAccountService->saveAccount(
                dto:       $dto,
                userId:    $userId,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            );

            Session::flash('success', Translator::trans('emails.admin.messages.account_created', ['name' => $dto->name]));
            Response::redirect('/admin/mail?tab=accounts');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/admin/mail-accounts/create');
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('emails.admin.messages.account_save_error', ['message' => $e->getMessage()]));
            Response::redirect('/admin/mail-accounts/create');
        }
    }

    public function edit(Request $request): void
    {
        $id      = (int) $request->param('id');
        $account = $this->mailAccountService->getAccountById($id);

        if ($account === null) {
            Response::abort($request, 404, Translator::trans('emails.admin.messages.account_not_found'));
        }

        $serviceCenters = $this->serviceCenterRepository?->findAll() ?? [];

        View::render('admin/mail_accounts/form', [
            'pageTitle'      => Translator::trans('emails.admin.account_edit_page_title', ['name' => $account->name]),
            'account'        => $account,
            'serviceCenters' => $serviceCenters,
        ]);
    }

    public function update(Request $request): void
    {
        $id        = (int) $request->param('id');
        $rawUserId = (int) (Session::get('user_id') ?? 0);
        $userId    = $rawUserId > 0 ? $rawUserId : null;
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        try {
            $dto = $this->extractDtoFromRequest($request);
            $this->mailAccountService->saveAccount(
                dto:         $dto,
                existingId:  $id,
                userId:      $userId,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            );

            Session::flash('success', Translator::trans('emails.admin.messages.account_updated', ['name' => $dto->name]));
            Response::redirect('/admin/mail?tab=accounts');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/mail-accounts/{$id}/edit");
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('emails.admin.messages.account_update_error', ['message' => $e->getMessage()]));
            Response::redirect("/admin/mail-accounts/{$id}/edit");
        }
    }

    public function toggle(Request $request): void
    {
        $id        = (int) $request->param('id');
        $field     = (string) $request->input('field', 'is_ingest_enabled');
        $rawUserId = (int) (Session::get('user_id') ?? 0);
        $userId    = $rawUserId > 0 ? $rawUserId : null;
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        try {
            $this->mailAccountService->toggleStatus($id, $field, $userId, $ipAddress, $userAgent);
            Session::flash('success', Translator::trans('emails.admin.messages.account_status_updated'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('emails.admin.messages.account_status_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/mail?tab=accounts');
    }

    public function delete(Request $request): void
    {
        $id        = (int) $request->param('id');
        $rawUserId = (int) (Session::get('user_id') ?? 0);
        $userId    = $rawUserId > 0 ? $rawUserId : null;
        $ipAddress = (string) ($request->server['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = (string) ($request->server['HTTP_USER_AGENT'] ?? 'WebGUI');

        try {
            $this->mailAccountService->deleteAccount($id, $userId, $ipAddress, $userAgent);
            Session::flash('success', Translator::trans('emails.admin.messages.account_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('emails.admin.messages.account_delete_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/mail?tab=accounts');
    }

    private function extractDtoFromRequest(Request $request): SaveMailAccountDto
    {
        $providerType = MailProviderType::tryFrom((string) $request->input('provider_type', 'ms_graph'))
            ?? MailProviderType::MS_GRAPH;

        $graphPostAction = MailPostProcessAction::tryFrom((string) $request->input('graph_post_action', 'mark_read'))
            ?? MailPostProcessAction::MARK_READ;

        $authCheckMode = MailAuthCheckMode::tryFrom((string) $request->input('auth_check_mode', 'off'))
            ?? MailAuthCheckMode::OFF;
        $trustedAuthservId = trim((string) $request->input('trusted_authserv_id', '')) ?: null;

        $defaultCategoryFallback = Translator::trans('emails.admin.account_form.default_category_default');
        $targetServiceCenterId   = (int) $request->input('target_service_center_id', 1);
        $defaultCategory         = trim((string) $request->input('default_category', $defaultCategoryFallback));

        return new SaveMailAccountDto(
            name:                  trim((string) $request->input('name', '')),
            emailAddress:          trim((string) $request->input('email_address', '')),
            fromName:              trim((string) $request->input('from_name', 'ServiceAnker Service Desk')),
            providerType:          $providerType,
            targetServiceCenterId: $targetServiceCenterId > 0 ? $targetServiceCenterId : 1,
            defaultCategory:       $defaultCategory !== '' ? $defaultCategory : $defaultCategoryFallback,
            tenantId:              trim((string) $request->input('tenant_id', '')) ?: null,
            clientId:              trim((string) $request->input('client_id', '')) ?: null,
            clientSecret:          trim((string) $request->input('client_secret', '')) ?: null,
            graphMailboxUpn:       trim((string) $request->input('graph_mailbox_upn', '')) ?: null,
            graphFolder:           trim((string) $request->input('graph_folder', 'Inbox')) ?: 'Inbox',
            graphPostAction:       $graphPostAction,
            graphArchiveFolder:    trim((string) $request->input('graph_archive_folder', 'Archive')) ?: 'Archive',
            imapHost:              trim((string) $request->input('imap_host', '')) ?: null,
            imapPort:              $request->input('imap_port') !== null ? (int) $request->input('imap_port') : 993,
            imapEncryption:        trim((string) $request->input('imap_encryption', 'ssl')),
            imapUsername:          trim((string) $request->input('imap_username', '')) ?: null,
            imapPassword:          trim((string) $request->input('imap_password', '')) ?: null,
            smtpHost:              trim((string) $request->input('smtp_host', '')) ?: null,
            smtpPort:              $request->input('smtp_port') !== null ? (int) $request->input('smtp_port') : 587,
            smtpEncryption:        trim((string) $request->input('smtp_encryption', 'starttls')),
            smtpUsername:          trim((string) $request->input('smtp_username', '')) ?: null,
            smtpPassword:          trim((string) $request->input('smtp_password', '')) ?: null,
            isIngestEnabled:       $request->has('is_ingest_enabled'),
            isOutboundEnabled:     $request->has('is_outbound_enabled'),
            isDefaultOutbound:     $request->has('is_default_outbound'),
            importAttachments:     $request->has('import_attachments'),
            authCheckMode:         $authCheckMode,
            trustedAuthservId:     $trustedAuthservId,
        );
    }
}
