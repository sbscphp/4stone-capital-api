<?php

namespace App\Http\Requests\SiteBlock;

use App\Http\Requests\Concerns\ValidatesContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates and updates a site block. A block has no address of its own, so it takes no SEO data,
 * summary or cover image.
 */
class SaveSiteBlockRequest extends FormRequest
{
    use ValidatesContent;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('post') ? ['required'] : ['sometimes', 'required'];

        return [
            'slug' => [...$presence, ...$this->slugRules('site_blocks', $this->route('siteBlock'))],
            'title' => [...$presence, 'string', 'max:255'],
            ...$this->sectionRules(),
        ];
    }
}
