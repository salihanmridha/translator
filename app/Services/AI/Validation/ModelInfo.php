<?php

namespace App\Services\AI\Validation;

class ModelInfo
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?int $maxTokens = null,
        public readonly ?array $capabilities = null
    ) {}
}
