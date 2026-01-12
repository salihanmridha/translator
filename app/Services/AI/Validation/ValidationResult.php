<?php

namespace App\Services\AI\Validation;

class ValidationResult
{
    public function __construct(
        public readonly bool $isValid,
        public readonly ?string $errorMessage = null,
        public readonly ?array $metadata = null
    ) {}
}
