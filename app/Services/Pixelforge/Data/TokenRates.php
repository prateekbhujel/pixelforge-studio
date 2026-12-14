<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use InvalidArgumentException;

final readonly class TokenRates
{
    public function __construct(
        public string $inputTextTokens,
        public string $inputImageTokens,
        public string $outputTokens,
        public string $reasoningTokens,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $key) {
            if (! isset($data[$key]) || ! is_string($data[$key])) {
                throw new InvalidArgumentException("Missing or invalid token rate [{$key}].");
            }
        }

        return new self(
            inputTextTokens: $data['input_text_tokens'],
            inputImageTokens: $data['input_image_tokens'],
            outputTokens: $data['output_tokens'],
            reasoningTokens: $data['reasoning_tokens'],
        );
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }
}
