@extends('common::backend.layout')

@section('page-title', '分类管理')

@push('scripts')
    <script src="{{ asset('common/js/backend-categories.js') }}" defer></script>
@endpush

@section('content')
    @php($state = $table->state)
    @php($labels = \App\common\Services\BackendCategoryTable::COLUMNS)
    @php($columns = $table->columns())
    @php($hiddenColumns = array_diff($state['order'], $columns))
    @php($canEdit = \Illuminate\Support\Facades\Gate::allows($categoryRoute.'edit'))
    @php($canDelete = \Illuminate\Support\Facades\Gate::allows($categoryRoute.'delete'))
    @php($showActions = $canEdit || $canDelete)

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">分类管理</h1>
        @can($categoryRoute.'create')
            <a href="{{ route($categoryRoute.'create', absolute: false) }}"
               class="inline-flex min-h-10 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground">
                新增分类
            </a>
        @endcan
    </div>

    @if (session('category_status'))
        <p role="status" class="mt-3 text-sm">{{ session('category_status') }}</p>
    @endif

    @if ($errors->any())
        <ul role="alert" class="mt-3 list-disc space-y-1 pl-5 text-sm text-destructive">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form id="category-table-form" method="POST" action="{{ route($categoryRoute.'table', absolute: false) }}" novalidate
          class="mt-5 space-y-3 text-sm">
        @csrf
        <button type="submit" name="operation" value="filter" hidden>应用筛选</button>

        <div class="flex flex-wrap items-center gap-2">
            <button type="submit" name="operation" value="filter" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">应用筛选</button>
            <button type="submit" name="operation" value="selection" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">保存勾选</button>
            @if ($state['onlySelected'])
                <button type="submit" name="operation" value="matching" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">退出勾选筛选</button>
            @else
                <button type="submit" name="operation" value="selected" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">仅显示勾选行</button>
            @endif
            <button type="submit" name="operation" value="clear-selection" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">清空勾选</button>
            @if ($state['showHidden'])
                <button type="submit" name="operation" value="show" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">恢复勾选行</button>
                <button type="submit" name="operation" value="visible" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">返回可见行</button>
            @else
                <button type="submit" name="operation" value="hide" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">隐藏勾选行</button>
                <button type="submit" name="operation" value="hidden" class="min-h-10 rounded-md border border-input bg-card px-3 hover:bg-accent">查看隐藏行</button>
            @endif
            @can($categoryRoute.'download')
                <button type="submit" name="operation" value="selection" formaction="{{ route($categoryRoute.'download', absolute: false) }}"
                        class="min-h-10 rounded-md border border-input bg-card px-3 font-medium hover:bg-accent">下载 CSV</button>
            @endcan
        </div>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <label class="flex items-center gap-2">
                每页条数
                <select name="per_page" class="min-h-9 rounded-md border border-input bg-card px-2">
                    @foreach (\App\common\Services\BackendCategoryTable::PAGE_SIZES as $size)
                        <option value="{{ $size }}" @selected($state['perPage'] === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </label>
            <p class="text-muted-foreground">
                已勾选 {{ count($state['selected']) }} 条 · 已隐藏 {{ count($state['hidden']) }} 条
                @if ($state['showHidden']) · 正在查看隐藏行 @endif
                @if ($state['onlySelected']) · 仅显示勾选行 @endif
            </p>
            <details>
                <summary class="cursor-pointer rounded-md px-2 py-1 font-medium">显示列</summary>
                <fieldset class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
                    <legend class="sr-only">选择要显示的列</legend>
                    @foreach ($state['order'] as $column)
                        <input type="hidden" name="column_order[]" value="{{ $column }}">
                        <label class="flex items-center gap-1.5">
                            <input type="checkbox" name="visible_columns[]" value="{{ $column }}" @checked(in_array($column, $columns, true))>
                            {{ $labels[$column] }}
                        </label>
                    @endforeach
                    <button type="submit" name="operation" value="columns" data-apply-columns
                            class="min-h-9 rounded-md border border-input bg-card px-3 hover:bg-accent">应用显示列</button>
                </fieldset>
            </details>
        </div>

        @if ($hiddenColumns !== [])
            <fieldset class="flex flex-wrap items-center gap-2 rounded-md border border-border px-3 py-2">
                <legend class="px-1 text-muted-foreground">隐藏列的筛选</legend>
                @foreach ($hiddenColumns as $column)
                    @include('common::backend.categories.filter', ['column' => $column])
                @endforeach
            </fieldset>
        @endif

        <div tabindex="0" role="region" aria-label="分类数据，可横向滚动"
             class="overflow-x-auto rounded-lg border border-border bg-card focus-visible:outline-2 focus-visible:outline-ring">
            <table class="w-full text-left">
                <caption class="sr-only">分类列表</caption>
                <thead class="bg-muted text-foreground">
                    <tr class="border-b border-border">
                        <th scope="col" rowspan="2" class="p-3">
                            <span class="sr-only">勾选</span>
                            <input type="checkbox" data-select-page aria-label="勾选本页全部分类" hidden>
                        </th>
                        @foreach ($columns as $column)
                            <th scope="col" data-category-column="{{ $column }}"
                                @if ($state['sort'] === $column) aria-sort="{{ $state['direction'] === 'asc' ? 'ascending' : 'descending' }}" @endif
                                class="px-3 pt-2 font-semibold whitespace-nowrap">
                                <button type="submit" name="operation" value="sort-{{ $column }}" class="min-h-9 rounded-md hover:underline">
                                    {{ $labels[$column] }}
                                    @if ($state['sort'] === $column)
                                        <span aria-hidden="true">{{ $state['direction'] === 'asc' ? '↑' : '↓' }}</span>
                                    @endif
                                </button>
                                <button type="button" data-move-column aria-label="移动{{ $labels[$column] }}列，可用左右方向键"
                                        title="拖动调整列顺序" hidden
                                        class="ml-1 h-9 min-w-9 cursor-grab touch-none rounded-md border border-input bg-card active:cursor-grabbing">↔</button>
                            </th>
                        @endforeach
                        @if ($showActions)
                            <th scope="col" rowspan="2" class="min-w-24 p-3">操作</th>
                        @endif
                    </tr>
                    <tr class="border-b border-border">
                        @foreach ($columns as $column)
                            <td class="px-3 py-2">
                                @include('common::backend.categories.filter', ['column' => $column])
                            </td>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $category)
                        <tr class="border-b border-border last:border-b-0">
                            <td class="p-3">
                                <input type="hidden" name="page_ids[]" value="{{ $category->id }}">
                                <input type="checkbox" name="selected_ids[]" value="{{ $category->id }}"
                                       aria-label="勾选分类 {{ $category->name }}"
                                       @checked(in_array($category->id, $state['selected'], true))>
                            </td>
                            @foreach ($columns as $column)
                                <td class="px-3 py-2 {{ $column === 'name' ? 'min-w-40 max-w-sm break-words' : 'whitespace-nowrap' }}">
                                    {{ $table::cell($category, $column) }}
                                </td>
                            @endforeach
                            @if ($showActions)
                                <td class="p-3 whitespace-nowrap">
                                    @if ($canEdit)
                                        <a href="{{ route($categoryRoute.'edit', ['category' => $category->id], absolute: false) }}"
                                           aria-label="编辑分类 {{ $category->name }}" class="mr-3 font-medium underline underline-offset-4">编辑</a>
                                    @endif
                                    @if ($canDelete)
                                        <a href="{{ route($categoryRoute.'confirm-deletion', ['category' => $category->id], absolute: false) }}"
                                           aria-label="删除分类 {{ $category->name }}" class="font-medium text-destructive underline underline-offset-4">删除</a>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($columns) + ($showActions ? 2 : 1) }}" class="p-5 text-center text-muted-foreground">没有符合条件的分类。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <nav aria-label="分类分页" class="flex flex-wrap items-center gap-2">
            <p class="mr-1 text-muted-foreground">共 {{ $rows->total() }} 条 · 第 {{ $rows->currentPage() }} / {{ $rows->lastPage() }} 页</p>
            @if ($rows->hasPages())
                <button type="submit" name="operation" value="previous" @disabled($rows->onFirstPage())
                        class="min-h-9 rounded-md border border-input bg-card px-3 hover:bg-accent disabled:opacity-40">上一页</button>
                <button type="submit" name="operation" value="next" @disabled(!$rows->hasMorePages())
                        class="min-h-9 rounded-md border border-input bg-card px-3 hover:bg-accent disabled:opacity-40">下一页</button>
                <input type="number" name="page" min="1" max="{{ $rows->lastPage() }}" value="{{ $rows->currentPage() }}"
                       aria-label="跳转页码" class="min-h-9 w-20 rounded-md border border-input bg-card px-2">
                <button type="submit" name="operation" value="jump"
                        class="min-h-9 rounded-md border border-input bg-card px-3 hover:bg-accent">跳转</button>
            @endif
        </nav>
    </form>
@endsection
