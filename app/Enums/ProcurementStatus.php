<?php
declare(strict_types=1);

namespace App\Enums;

enum ProcurementStatus: string
{
    case DRAFT                    = 'draft';
    case SUBMITTED                = 'submitted';
    case IN_REVIEW                = 'in_review';
    case CLARIFICATION_NEEDED     = 'clarification_needed';
    case APPROVED                 = 'approved';
    case APPROVED_WITH_CONDITIONS = 'approved_with_conditions';
    case PURCHASING               = 'purchasing';
    case ROLLOUT                  = 'rollout';
    case COMPLETED                = 'completed';
    case REJECTED                 = 'rejected';
    case CANCELLED                = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT                    => 'Entwurf',
            self::SUBMITTED                => 'Eingereicht',
            self::IN_REVIEW                => 'In Fachprüfung',
            self::CLARIFICATION_NEEDED     => 'Rückfrage offen',
            self::APPROVED                 => 'Freigegeben',
            self::APPROVED_WITH_CONDITIONS => 'Freigegeben mit Auflagen',
            self::PURCHASING               => 'In Beschaffung / Einkauf',
            self::ROLLOUT                  => 'Technische Bereitstellung',
            self::COMPLETED                => 'Abgeschlossen (Im Betrieb)',
            self::REJECTED                 => 'Abgelehnt',
            self::CANCELLED                => 'Storniert',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT                    => 'badge-neutral',
            self::SUBMITTED                => 'badge-info',
            self::IN_REVIEW                => 'badge-info',
            self::CLARIFICATION_NEEDED     => 'badge-warning',
            self::APPROVED                 => 'badge-success',
            self::APPROVED_WITH_CONDITIONS => 'badge-warning',
            self::PURCHASING               => 'badge-info',
            self::ROLLOUT                  => 'badge-info',
            self::COMPLETED                => 'badge-success',
            self::REJECTED                 => 'badge-danger',
            self::CANCELLED                => 'badge-neutral',
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::COMPLETED, self::REJECTED, self::CANCELLED => true,
            default => false,
        };
    }

    public function allowsTransition(): bool
    {
        return match ($this) {
            self::APPROVED, self::APPROVED_WITH_CONDITIONS, self::PURCHASING, self::ROLLOUT, self::COMPLETED => true,
            default => false,
        };
    }
}

