<?php
declare(strict_types=1);

namespace App\Events\Contracts;

interface EventListenerInterface
{
    public function handle(object $event): void;
}
