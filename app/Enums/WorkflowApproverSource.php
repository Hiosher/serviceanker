<?php
declare(strict_types=1);

namespace App\Enums;

enum WorkflowApproverSource: string
{
    case ROLE = 'role';
    case CI_OWNER = 'ci_owner';
    case USER = 'user';
    case IRM_POSITION = 'irm_position';
    case IRM_SUPERVISOR = 'irm_supervisor';
    case CUSTOM_GROUP = 'custom_group';
    case LDAP_GROUP = 'ldap_group';
    case SERVICE_CENTER_LEAD = 'service_center_lead';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.workflow_approver_source.label.' . $this->value, [], $locale);
    }
}
