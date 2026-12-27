<?php

namespace App\common\Http\Requests;

use App\common\Services\BackendCategoryTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BackendCategoryTableRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $columns = array_keys(BackendCategoryTable::COLUMNS);
        $filters = 'exclude_unless:operation,filter,clear-id,clear-name,clear-date';

        return [
            'operation' => ['required', Rule::in([
                'filter', 'clear-id', 'clear-name', 'clear-date', 'previous', 'next', 'jump', 'selection', 'selected', 'matching',
                'hide', 'show', 'hidden', 'visible', 'columns', 'clear-selection',
                ...array_map(static fn (string $column): string => 'sort-'.$column, $columns),
            ])],
            'id_filter' => [$filters, 'exclude_if:operation,clear-id', 'nullable', 'integer', 'min:1'],
            'name_filter' => [$filters, 'exclude_if:operation,clear-name', 'nullable', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'status_filter' => [$filters, 'nullable', Rule::in(['active', 'inactive'])],
            'date_filter' => [$filters, 'exclude_if:operation,clear-date', 'nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'per_page' => [$filters, 'sometimes', Rule::in(BackendCategoryTable::PAGE_SIZES)],
            'page' => ['exclude_unless:operation,jump', 'required', 'integer', 'min:1', 'max:1000000'],
            'page_ids' => ['sometimes', 'array', 'list', 'max:100'],
            'page_ids.*' => ['integer', 'min:1', 'distinct'],
            'selected_ids' => ['sometimes', 'array', 'list', 'max:100'],
            'selected_ids.*' => ['integer', 'min:1', 'distinct'],
            'column_order' => ['exclude_unless:operation,columns', 'required', 'array', 'list', 'size:4'],
            'column_order.*' => ['string', 'distinct:strict', Rule::in($columns)],
            'visible_columns' => ['exclude_unless:operation,columns', 'required', 'array', 'list', 'min:1', 'max:4'],
            'visible_columns.*' => ['string', 'distinct:strict', Rule::in($columns)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['id_filter' => '编号', 'name_filter' => '分类名称', 'status_filter' => '状态', 'date_filter' => '更新日期', 'per_page' => '每页条数',
            'page' => '页码', 'visible_columns' => '显示列'];
    }
}
