<?php

namespace App\Http\Requests\Media;

use App\Enums\MediaKindEnum;
use App\Http\Requests\Media\Concerns\DescribesMedia;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A file is private unless `is_public` is sent, so forgetting it never exposes one.
 */
class UploadMediaRequest extends FormRequest
{
    use DescribesMedia;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * The type is read from the file's content, not from its name.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $mimeTypes = array_merge(...array_map(fn (MediaKindEnum $kind): array => $kind->mimeTypes(), MediaKindEnum::cases()));

        return [
            'file' => ['bail', 'required', 'file', 'mimetypes:'.implode(',', $mimeTypes), $this->fitsItsKind(...)],
            'is_public' => ['sometimes', 'required', 'boolean'],
            'title' => ['nullable', 'string', 'max:255'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'context' => ['nullable', ...$this->contextRules()],
        ];
    }

    /**
     * Forms with a file can only send text; the `boolean` rule does not take "true" and "false".
     */
    protected function prepareForValidation(): void
    {
        $value = $this->input('is_public');

        if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
            $this->merge(['is_public' => strtolower($value) === 'true']);
        }
    }

    private function fitsItsKind(string $attribute, mixed $value, Closure $fail): void
    {
        $kind = $value instanceof UploadedFile ? MediaKindEnum::fromMimeType($value->getMimeType()) : null;

        if ($kind !== null && $value->getSize() > $kind->maxKilobytes() * 1024) {
            $fail("{$kind->label()} files may not be larger than ".($kind->maxKilobytes() / 1024).' MB.');
        }
    }
}
