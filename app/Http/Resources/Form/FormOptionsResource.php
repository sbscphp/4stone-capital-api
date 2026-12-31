<?php

namespace App\Http\Resources\Form;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the website shows with its forms. Wraps the consent text.
 *
 * @property string $resource
 */
class FormOptionsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['consent_text' => $this->resource];
    }
}
