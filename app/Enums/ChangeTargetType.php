<?php
declare(strict_types=1);

namespace App\Enums;

/**
 * Entweder-Oder-Zielzuordnung eines Changes:
 * Entweder auf 1..n CMDB-Assets ODER auf einen verwaltbaren Ausbringungstyp.
 */
enum ChangeTargetType: string
{
    case CMDB_ASSETS     = 'cmdb_assets';
    case DEPLOYMENT_TYPE = 'deployment_type';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.change_target_type.label.' . $this->value, [], $locale);
    }
}
