<?php

declare(strict_types=1);

namespace App\Services\Pixelforge\Data;

use InvalidArgumentException;

final readonly class TokenUsage
{
    public function __construct(
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
        public int $totalTokens,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        foreach (['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'] as $key) {
            if (! isset($data[$key]) || ! is_int($data[$key])) {
                throw new InvalidArgumentException("Missing or invalid token usage [{$key}].");
            }
        }

        $inputText = $data['input_text_tokens'];
        $inputImage = $data['input_image_tokens'];
        $output = $data['output_tokens'];
        $reasoning = $data['reasoning_tokens'];
        $total = isset($data['total_tokens']) && is_int($data['total_tokens'])
            ? $data['total_tokens']
            : ($inputText + $inputImage + $output + $reasoning);

        return new self(
            inputTextTokens: $inputText,
            inputImageTokens: $inputImage,
            outputTokens: $output,
            reasoningTokens: $reasoning,
            totalTokens: $total,
        );
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
            'total_tokens' => $this->totalTokens,
        ];
    }
}
