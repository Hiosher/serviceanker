<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\IconHelper;
use App\Core\View;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use DateTimeImmutable;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

final class CollapsibleTicketHistoryTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testChevronUpIconRenderer();
        $this->testCollapsibleStreamViewRendering();
        $this->testSingleCommentIsOpenByDefault();
        $this->testCssContainsCollapsibleRules();

        echo "[OK] CollapsibleTicketHistoryTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testChevronUpIconRenderer(): void
    {
        $svg = IconHelper::render('chevron-up', ['class' => 'test-icon']);
        $this->assert(str_contains($svg, '<svg'), 'SVG tag should be rendered');
        $this->assert(str_contains($svg, 'points="18 15 12 9 6 15"'), 'Chevron-up coordinates must be present');
        $this->assert(str_contains($svg, 'class="icon icon-chevron-up test-icon"'), 'Class attribute must be preserved');
    }

    private function testCollapsibleStreamViewRendering(): void
    {
        $utc = new \DateTimeZone('UTC');
        $ticket = $this->createMockTicket();

        $comments = [
            new TicketComment(
                id: 1,
                ticketId: 100,
                authorId: 10,
                authorName: 'Max Melder',
                authorRole: UserRole::REQUESTER,
                body: 'Erste Störungsmeldung: Drucken geht nicht.',
                isInternal: false,
                isEmail: false,
                emailId: null,
                createdAt: new DateTimeImmutable('2026-10-27 08:00:00', $utc)
            ),
            new TicketComment(
                id: 2,
                ticketId: 100,
                authorId: 5,
                authorName: 'Anna Agent',
                authorRole: UserRole::AGENT,
                body: 'Habe den Printserver neu gestartet.',
                isInternal: true,
                isEmail: false,
                emailId: null,
                createdAt: new DateTimeImmutable('2026-10-27 08:15:00', $utc)
            ),
            new TicketComment(
                id: 3,
                ticketId: 100,
                authorId: 5,
                authorName: 'Anna Agent',
                authorRole: UserRole::AGENT,
                body: 'Bitte erneut testen, ob der Druckauftrag durchgeht.',
                isInternal: false,
                isEmail: false,
                emailId: null,
                createdAt: new DateTimeImmutable('2026-10-27 08:20:00', $utc)
            ),
        ];

        // Session & Environment Mock
        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.save_path', sys_get_temp_dir());
            @session_start();
        }
        $_SESSION['csrf_token'] = 'test-token';
        $_SESSION['user_id'] = 5;

        // Render view in output buffer
        ob_start();
        try {
            extract([
                'pageTitle'           => 'INC#2026-10-27-0001 – Test-Ticket',
                'ticket'              => $ticket,
                'catalogItem'         => null,
                'changeDetail'        => null,
                'comments'            => $comments,
                'attachments'         => [],
                'allowedNextStatuses' => [],
                'assignableStaff'     => [],
                'approvals'           => [],
                'workflowSteps'       => [],
                'isWorkflowBlocked'   => false,
                'childTickets'        => [],
                'linkedAssets'        => [],
                'currentRole'         => UserRole::AGENT,
                'impacts'             => Impact::cases(),
                'urgencies'           => Urgency::cases(),
                'serviceCenters'      => [],
                'linkedBroadcasts'    => [],
                'activeBroadcasts'    => [],
                'senderContext'       => null,
                'emailsByCommentId'   => [],
                'threadEmails'        => [],
                'initialInboundEmail' => null,
            ]);
            require dirname(__DIR__, 2) . '/views/tickets/show.php';
            $html = ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        // 1. Prüfe, dass Verlauf-Kopf den Umschalter "Alle aufklappen" enthält
        $this->assert(str_contains($html, 'id="btn-toggle-all-comments"'), 'Toggle-All button must be rendered for multiple comments');
        $this->assert(str_contains($html, 'Alle aufklappen'), 'Toggle button should initially offer "Alle aufklappen"');

        // 2. Prüfe, dass die ersten beiden Kommentare eingeklappt sind (ohne 'open')
        $this->assert(preg_match('/<details id="comment-1"[^>]*class="[^"]*comment-collapsible[^"]*"[^>]*>/', $html) === 1, 'Comment 1 must be rendered as details');
        $this->assert(!preg_match('/<details id="comment-1"[^>]*\bopen\b/', $html), 'Comment 1 must NOT be open by default');

        $this->assert(preg_match('/<details id="comment-2"[^>]*class="[^"]*comment-collapsible[^"]*"[^>]*>/', $html) === 1, 'Comment 2 must be rendered as details');
        $this->assert(!preg_match('/<details id="comment-2"[^>]*\bopen\b/', $html), 'Comment 2 must NOT be open by default');

        // 3. Prüfe, dass der letzte (3.) Kommentar geöffnet ist (mit 'open')
        $this->assert(preg_match('/<details id="comment-3"[^>]*\bopen\b/', $html) === 1, 'Comment 3 (the last one) MUST be open by default');

        // 4. Prüfe, dass die Vorschau-Snippets gerendert werden
        $this->assert(str_contains($html, 'comment-collapsed-preview'), 'Collapsed preview snippet class must be present');
        $this->assert(str_contains($html, 'Erste Störungsmeldung: Drucken geht nicht.'), 'Snippet content must be present in DOM');
    }

    private function testSingleCommentIsOpenByDefault(): void
    {
        $utc = new \DateTimeZone('UTC');
        $ticket = $this->createMockTicket();

        $comments = [
            new TicketComment(
                id: 42,
                ticketId: 100,
                authorId: 10,
                authorName: 'Max Melder',
                authorRole: UserRole::REQUESTER,
                body: 'Einziger Kommentar.',
                isInternal: false,
                isEmail: false,
                emailId: null,
                createdAt: new DateTimeImmutable('2026-10-27 09:00:00', $utc)
            ),
        ];

        ob_start();
        try {
            extract([
                'pageTitle'           => 'INC#2026-10-27-0001 – Test-Ticket',
                'ticket'              => $ticket,
                'catalogItem'         => null,
                'changeDetail'        => null,
                'comments'            => $comments,
                'attachments'         => [],
                'allowedNextStatuses' => [],
                'assignableStaff'     => [],
                'approvals'           => [],
                'workflowSteps'       => [],
                'isWorkflowBlocked'   => false,
                'childTickets'        => [],
                'linkedAssets'        => [],
                'currentRole'         => UserRole::AGENT,
                'impacts'             => Impact::cases(),
                'urgencies'           => Urgency::cases(),
                'serviceCenters'      => [],
                'linkedBroadcasts'    => [],
                'activeBroadcasts'    => [],
                'senderContext'       => null,
                'emailsByCommentId'   => [],
                'threadEmails'        => [],
                'initialInboundEmail' => null,
            ]);
            require dirname(__DIR__, 2) . '/views/tickets/show.php';
            $html = ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        // Bei nur einem Kommentar ist der Umschalter "Alle aufklappen" nicht notwendig
        $this->assert(!str_contains($html, 'id="btn-toggle-all-comments"'), 'Toggle button is not needed for single comment');
        // Aber der einzelne Kommentar ist geöffnet
        $this->assert(preg_match('/<details id="comment-42"[^>]*\bopen\b/', $html) === 1, 'Single comment must be open by default');
    }

    private function testCssContainsCollapsibleRules(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/components.css');
        $this->assert(str_contains($css, 'details.comment-card.comment-collapsible'), 'CSS must define details.comment-card.comment-collapsible');
        $this->assert(str_contains($css, '.comment-collapsed-preview'), 'CSS must define .comment-collapsed-preview');
        $this->assert(str_contains($css, 'details.comment-card.comment-collapsible[open] .collapse-chevron'), 'CSS must define rotation for open chevron');
    }

    private function createMockTicket(): Ticket
    {
        $utc = new \DateTimeZone('UTC');
        return new Ticket(
            id: 100,
            ticketNumber: 'INC#2026-10-27-0001',
            type: TicketType::INCIDENT,
            catalogItemId: null,
            catalogItemName: null,
            requesterId: 10,
            requesterName: 'Max Melder',
            requesterDepartment: 'IT',
            assignedAgentId: 5,
            assignedAgentName: 'Anna Agent',
            masterTicketId: null,
            title: 'Drucker defekt',
            description: 'Drucker reagiert nicht',
            category: 'Hardware',
            status: TicketStatus::IN_PROGRESS,
            impact: Impact::LOW,
            urgency: Urgency::LOW,
            priority: Priority::P4_LOW,
            customFields: null,
            resolutionSummary: null,
            version: 1,
            resolvedAt: null,
            closedAt: null,
            createdAt: new DateTimeImmutable('2026-10-27 08:00:00', $utc),
            updatedAt: new DateTimeImmutable('2026-10-27 08:30:00', $utc),
            serviceCenterId: 1
        );
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new \RuntimeException("Assertion failed: {$message}");
        }
    }
}
