<?php
declare(strict_types=1);

namespace App\Enums;

enum LlmProvider: string
{
    case OLLAMA            = 'ollama';
    case OPENAI_COMPATIBLE = 'openai_compatible';

    public function label(): string
    {
        return match ($this) {
            self::OLLAMA            => 'Ollama (On-Premise / Local Daemon)',
            self::OPENAI_COMPATIBLE => 'OpenAI-Kompatibel (v1/chat/completions)',
        };
    }
}
