<?php
declare(strict_types=1);

namespace App\Enums;

enum SystemModule: string
{
    case TICKETING         = 'ticketing';
    case CHANGE_MANAGEMENT = 'change_management';
    case CMDB              = 'cmdb';
    case IRM               = 'irm';
    case KNOWLEDGE_BASE    = 'knowledge_base';
    case REPORTING_CSAT    = 'reporting_csat';
    case STATUS_PAGE       = 'status_page';
    case AI_ASSISTANT      = 'ai_assistant';
    case PROBLEM_MANAGEMENT = 'problem_management';
    case MAJOR_INCIDENTS    = 'major_incidents';
    case CANNED_RESPONSES_MACROS = 'canned_responses_macros';
    case CONTRACT_AND_LICENSE_MANAGEMENT = 'contract_and_license_management';
    case APP_PROCUREMENT   = 'app_procurement';
    case SCIM = 'scim';
    case SELF_SERVICE_ORDERS = 'self_service_orders';
    case VULNERABILITY_MANAGEMENT = 'vulnerability_management';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.system_module.label.' . $this->value, [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.system_module.description.' . $this->value, [], $locale);
    }

    public function icon(): string
    {
        return match ($this) {
            self::TICKETING          => 'ticket',
            self::CHANGE_MANAGEMENT  => 'calendar',
            self::CMDB               => 'database',
            self::IRM                => 'shield',
            self::KNOWLEDGE_BASE     => 'book-open',
            self::REPORTING_CSAT     => 'bar-chart',
            self::STATUS_PAGE        => 'activity',
            self::AI_ASSISTANT       => 'sparkles',
            self::PROBLEM_MANAGEMENT => 'alert-octagon',
            self::MAJOR_INCIDENTS    => 'zap',
            self::CANNED_RESPONSES_MACROS => 'file-text',
            self::CONTRACT_AND_LICENSE_MANAGEMENT => 'briefcase',
            self::APP_PROCUREMENT    => 'layers',
            self::SCIM               => 'users',
            self::SELF_SERVICE_ORDERS => 'file-text',
            self::VULNERABILITY_MANAGEMENT => 'shield-check',
        };
    }

    public function settingKey(): string
    {
        return 'module.' . $this->value . '.enabled';
    }

    public function envKey(): string
    {
        return 'MODULE_' . strtoupper($this->value) . '_ENABLED';
    }

    public function manualBasename(): string
    {
        return match ($this) {
            self::TICKETING                       => '01_ticketing.md',
            self::CHANGE_MANAGEMENT               => '02_change_management.md',
            self::CMDB                            => '03_cmdb.md',
            self::IRM                             => '04_irm.md',
            self::KNOWLEDGE_BASE                  => '05_knowledge_base.md',
            self::REPORTING_CSAT                  => '06_reporting_csat.md',
            self::STATUS_PAGE                     => '07_status_page.md',
            self::AI_ASSISTANT                    => '08_ai_assistant.md',
            self::PROBLEM_MANAGEMENT              => '09_problem_management.md',
            self::MAJOR_INCIDENTS                 => '10_major_incidents.md',
            self::CANNED_RESPONSES_MACROS         => '11_canned_responses_macros.md',
            self::CONTRACT_AND_LICENSE_MANAGEMENT => '12_contract_and_license_management.md',
            self::APP_PROCUREMENT                 => '13_app_procurement.md',
            self::SCIM                            => '14_scim.md',
            self::SELF_SERVICE_ORDERS             => '15_self_service_orders.md',
            self::VULNERABILITY_MANAGEMENT        => '16_vulnerability_management.md',
        };
    }

    public function userManualDocPath(): string
    {
        return 'modules/user/' . $this->manualBasename();
    }

    public function adminManualDocPath(): string
    {
        return 'modules/admin/' . $this->manualBasename();
    }
}
