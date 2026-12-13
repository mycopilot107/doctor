<?php

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Validation\Rule;

class UpdateCmsPageRequest extends StoreCmsPageRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'slug' => ['required', 'string', 'max:255', Rule::unique('cms_pages', 'slug')->ignore($this->route('cms_page'))],
        ]);
    }
}
