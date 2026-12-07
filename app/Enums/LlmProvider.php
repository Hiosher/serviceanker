<?php
declare(strict_types=1);

namespace App\Enums;

enum LlmProvider: string
{
    case OLLAMA            = 'ollama';
    case OPENAI_COMPATIBLE = 'openai_compatible';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.llm_provider.label.' . $this->value, [], $locale);
    }
}
