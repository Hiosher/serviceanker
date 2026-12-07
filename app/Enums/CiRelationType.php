<?php
declare(strict_types=1);

namespace App\Enums;

enum CiRelationType: string
{
    case DEPENDS_ON   = 'depends_on';
    case CONNECTS_TO  = 'connects_to';
    case RUNS_ON      = 'runs_on';
    case INSTALLED_ON = 'installed_on';
    case BACKUP_OF    = 'backup_of';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.ci_relation_type.label.' . $this->value, [], $locale);
    }
}
