<?php

namespace App\common\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class BackendCategoryRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'active' => ['required', 'boolean'],
        ];
    }
}
