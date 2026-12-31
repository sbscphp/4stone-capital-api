<?php

namespace App\Http\Requests\Content;

use App\Http\Requests\BaseListRequest;

class ListContentVersionRequest extends BaseListRequest
{
    /**
     * The history of one page is short and always newest first, so it only has paging.
     */
    public function rules(): array
    {
        return ['per_page' => ['nullable', 'integer']];
    }
}
