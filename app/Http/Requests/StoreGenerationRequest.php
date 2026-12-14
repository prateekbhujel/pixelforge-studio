<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Rules\MaxUnicodeCharacters;
use App\Rules\PublicHttpUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreGenerationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $rawRefs = $this->input('reference_images');
        if (is_array($rawRefs)) {
            $filtered = array_values(array_filter(
                array_map(
                    static fn (mixed $item): mixed => is_string($item) ? trim($item) : $item,
                    $rawRefs,
                ),
                static fn (mixed $item): bool => $item !== '' && $item !== null,
            ));

            $this->merge(['reference_images' => $filtered]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'min:1', new MaxUnicodeCharacters(4000)],
            'size' => ['required', 'string', Rule::enum(ImageSize::class)],
            'quality' => ['required', 'string', Rule::enum(ImageQuality::class)],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['required', 'string', 'max:2048', new PublicHttpUrl],
        ];
    }

    public function promptText(): string
    {
        return (string) $this->validated('prompt');
    }

    public function imageSize(): ImageSize
    {
        return ImageSize::from((string) $this->validated('size'));
    }

    public function imageQuality(): ImageQuality
    {
        return ImageQuality::from((string) $this->validated('quality'));
    }

    /**
     * @return list<string>
     */
    public function referenceImages(): array
    {
        $images = $this->validated('reference_images', []);

        return is_array($images) ? array_values($images) : [];
    }
}
