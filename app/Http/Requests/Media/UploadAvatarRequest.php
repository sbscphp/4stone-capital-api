<?php

namespace App\Http\Requests\Media;

use App\Enums\MediaPurposeEnum;
use Illuminate\Contracts\Validation\ValidationRule;

class UploadAvatarRequest extends UploadMediaRequest
{
    public function purpose(): MediaPurposeEnum
    {
        return MediaPurposeEnum::AVATAR;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['file' => $this->fileRules()];
    }
}
