<?php

namespace App\Services\AI\Validation;

use App\Services\AI\Validation\Providers\OpenAIValidator;

class ValidationServiceFactory
{
    private array $validators = [
        'openai' => OpenAIValidator::class,
        'deepseek' => \App\Services\AI\Validation\Providers\DeepSeekValidator::class,
        'gemini' => \App\Services\AI\Validation\Providers\GeminiValidator::class,
    ];

    public function create(string $provider): ApiKeyValidationServiceInterface
    {
        if (!isset($this->validators[$provider])) {
            throw new \InvalidArgumentException("Unsupported provider: {$provider}");
        }

        $validatorClass = $this->validators[$provider];
        return app($validatorClass);
    }

    public function registerValidator(string $provider, string $class): void
    {
        $this->validators[$provider] = $class;
    }

    public function getSupportedProviders(): array
    {
        return array_keys($this->validators);
    }
}
