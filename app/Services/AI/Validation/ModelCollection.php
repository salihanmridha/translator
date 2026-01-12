<?php

namespace App\Services\AI\Validation;

class ModelCollection
{
    public function __construct(
        public readonly array $models, // Array of ModelInfo objects
        public readonly ?string $errorMessage = null
    ) {}
}
