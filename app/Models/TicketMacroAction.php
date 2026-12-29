<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\MacroActionType;
use App\Enums\TicketStatus;

/**
 * Reines Domänenmodell für einen Einzelschritt innerhalb eines 1-Klick-Aktions-Makros (F-032).
 */
final readonly class TicketMacroAction
{
    /**
     * @param array<string, mixed> $actionValue
     */
    public function __construct(
        public int $id,
        public int $macroId,
        public MacroActionType $actionType,
        public array $actionValue,
        public int $sortOrder = 0,
    ) {}

    /**
     * Menschenlesbare Kurzbeschreibung des Schritts für UI & Audit-Trail.
     */
    public function summary(): string
    {
        return match ($this->actionType) {
            MacroActionType::SET_STATUS => sprintf(
                'Status -> %s',
                TicketStatus::tryFrom((string) ($this->actionValue['status'] ?? ''))?->label()
                    ?? (string) ($this->actionValue['status'] ?? 'Unbekannt')
            ),
            MacroActionType::ASSIGN_USER => match ((string) ($this->actionValue['assign_to'] ?? 'current_user')) {
                'current_user', 'self' => 'Zuweisung -> Aktueller Bearbeiter',
                'unassign', 'none'     => 'Zuweisung -> Aufheben',
                default                => sprintf('Zuweisung -> Benutzer #%d', (int) ($this->actionValue['user_id'] ?? $this->actionValue['assign_to'] ?? 0)),
            },
            MacroActionType::SET_PRIORITY => sprintf(
                'Impact/Urgency -> %s / %s',
                (string) ($this->actionValue['impact'] ?? 'medium'),
                (string) ($this->actionValue['urgency'] ?? 'medium')
            ),
            MacroActionType::ADD_COMMENT => sprintf(
                '%s einfügen',
                !empty($this->actionValue['is_internal']) ? 'Interne Notiz' : 'Öffentlichen Kommentar'
            ),
            MacroActionType::SEND_EMAIL => sprintf(
                'E-Mail senden (%s)',
                (string) ($this->actionValue['recipient_type'] ?? 'requester') === 'third_party' ? 'Drittpartei' : 'Melder'
            ),
            MacroActionType::TRANSFER_SERVICE_CENTER => sprintf(
                'Transfer -> Service-Center #%d',
                (int) ($this->actionValue['service_center_id'] ?? 0)
            ),
            MacroActionType::SET_FOLLOW_UP => sprintf(
                'Wiedervorlage -> +%d %s',
                max(1, (int) ($this->actionValue['offset_amount'] ?? 3)),
                match ((string) ($this->actionValue['offset_unit'] ?? 'business_days')) {
                    'hours'         => 'Std.',
                    'calendar_days' => 'Tage',
                    default         => 'Werktage',
                }
            ),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'           => $this->id,
            'macro_id'     => $this->macroId,
            'action_type'  => $this->actionType->value,
            'action_label' => $this->actionType->label(),
            'action_value' => $this->actionValue,
            'sort_order'   => $this->sortOrder,
            'summary'      => $this->summary(),
        ];
    }
}

