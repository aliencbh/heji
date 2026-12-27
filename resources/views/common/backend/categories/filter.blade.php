@switch($column)
    @case('id')
        <div class="flex gap-1">
            <input type="text" name="id_filter" inputmode="numeric" maxlength="19" value="{{ $state['id'] }}"
                   aria-label="筛选编号" placeholder="编号"
                   class="min-h-9 w-24 rounded-md border border-input bg-background px-2">
            <button type="submit" name="operation" value="clear-id" aria-label="清除编号筛选" title="清除编号筛选"
                    class="min-h-9 min-w-9 rounded-md border border-input bg-background hover:bg-accent">×</button>
        </div>
        @break

    @case('name')
        <div class="flex gap-1">
            <input type="search" name="name_filter" maxlength="120" value="{{ $state['term'] }}"
                   aria-label="搜索分类名称" placeholder="搜索名称"
                   class="min-h-9 w-36 rounded-md border border-input bg-background px-2 [&::-webkit-search-cancel-button]:hidden">
            <button type="submit" name="operation" value="clear-name" aria-label="清除名称搜索" title="清除名称搜索"
                    class="min-h-9 min-w-9 rounded-md border border-input bg-background hover:bg-accent">×</button>
        </div>
        @break

    @case('active')
        <select name="status_filter" aria-label="筛选状态" class="min-h-9 rounded-md border border-input bg-background px-2">
            <option value="">全部状态</option>
            <option value="active" @selected($state['status'] === 'active')>启用</option>
            <option value="inactive" @selected($state['status'] === 'inactive')>停用</option>
        </select>
        @break

    @case('updated_at')
        <div class="flex gap-1">
            <input type="date" name="date_filter" value="{{ $state['date'] }}" aria-label="筛选更新日期"
                   class="min-h-9 rounded-md border border-input bg-background px-2">
            <button type="submit" name="operation" value="clear-date" aria-label="清除更新日期筛选" title="清除更新日期筛选"
                    class="min-h-9 min-w-9 rounded-md border border-input bg-background hover:bg-accent">×</button>
        </div>
        @break
@endswitch
