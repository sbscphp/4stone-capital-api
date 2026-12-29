<?php

namespace App\Http\Requests\Media;

use App\Enums\MediaKindEnum;
use App\Enums\MediaPurposeEnum;
use App\Models\Customer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Staff add to the website library; customers send onboarding documents.
     */
    public function purpose(): MediaPurposeEnum
    {
        return $this->user() instanceof Customer ? MediaPurposeEnum::ONBOARDING_DOCUMENT : MediaPurposeEnum::CONTENT;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => $this->fileRules(),
            'title' => ['nullable', 'string', 'max:255'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The type is read from the file's content, not from its name.
     *
     * @return array<mixed>
     */
    protected function fileRules(): array
    {
        return ['bail', 'required', 'file', 'mimetypes:'.implode(',', $this->purpose()->mimeTypes()), $this->fitsItsKind(...)];
    }

    private function fitsItsKind(string $attribute, mixed $value, Closure $fail): void
    {
        $kind = $value instanceof UploadedFile ? MediaKindEnum::fromMimeType($value->getMimeType()) : null;

        if ($kind === null) {
            return;
        }

        $limit = $this->purpose()->maxKilobytes($kind);

        if ($value->getSize() > $limit * 1024) {
            $fail("{$kind->label()} files may not be larger than ".($limit / 1024).' MB.');
        }
    }
}
