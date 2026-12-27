<?php

namespace App\common\Services;

use App\common\Models\BackendCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * @phpstan-type TableState array{
 *     id: int|null, term: string, status: string|null, date: string|null, sort: string, direction: 'asc'|'desc',
 *     page: int, perPage: int, selected: list<int>, hidden: list<int>,
 *     onlySelected: bool, showHidden: bool, order: list<string>, visible: list<string>
 * }
 */
final class BackendCategoryTable
{
    public const COLUMNS = [
        'id' => '编号',
        'name' => '分类名称',
        'active' => '状态',
        'updated_at' => '更新时间',
    ];

    public const PAGE_SIZES = [5, 10, 25, 50, 100];

    private const MAX_ROW_PREFERENCES = 2000;

    /** @var TableState */
    public array $state;

    public function __construct(private readonly Request $request)
    {
        $this->state = $request->session()->get($this->sessionKey(), [
            'id' => null,
            'term' => '',
            'status' => null,
            'date' => null,
            'sort' => 'id',
            'direction' => 'desc',
            'page' => 1,
            'perPage' => 5,
            'selected' => [],
            'hidden' => [],
            'onlySelected' => false,
            'showHidden' => false,
            'order' => array_keys(self::COLUMNS),
            'visible' => array_keys(self::COLUMNS),
        ]);
    }

    /** @param array<string, mixed> $input */
    public function apply(array $input): void
    {
        $operation = $input['operation'];
        $pageIds = array_map('intval', $input['page_ids'] ?? []);
        $checked = array_intersect(array_map('intval', $input['selected_ids'] ?? []), $pageIds);
        $selected = array_values(array_unique([
            ...array_diff($this->state['selected'], $pageIds),
            ...$checked,
        ]));
        $affected = match ($operation) {
            'hide' => array_diff($selected, $this->state['hidden']),
            'show' => array_intersect($selected, $this->state['hidden']),
            default => [],
        };

        $this->state['selected'] = match ($operation) {
            'clear-selection' => [],
            'hide', 'show' => array_values(array_diff($selected, $affected)),
            default => $selected,
        };

        if (str_starts_with($operation, 'sort-')) {
            $column = substr($operation, 5);
            $this->state['direction'] = $this->state['sort'] === $column && $this->state['direction'] === 'asc' ? 'desc' : 'asc';
            $this->state['sort'] = $column;
            $this->state['page'] = 1;
        } else {
            switch ($operation) {
                case 'filter':
                case 'clear-id':
                case 'clear-name':
                case 'clear-date':
                    $this->state['id'] = $operation === 'clear-id' || ! isset($input['id_filter']) ? null : (int) $input['id_filter'];
                    $this->state['term'] = $operation === 'clear-name' ? '' : ($input['name_filter'] ?? '');
                    $this->state['status'] = $input['status_filter'] ?? null;
                    $this->state['date'] = $operation === 'clear-date' ? null : ($input['date_filter'] ?? null);
                    $this->state['perPage'] = (int) ($input['per_page'] ?? $this->state['perPage']);
                    $this->state['page'] = 1;
                    break;

                case 'previous':
                case 'next':
                case 'jump':
                    // Start from the effective page in case records changed between requests.
                    $page = $this->rows()->currentPage();
                    $this->state['page'] = match ($operation) {
                        'previous' => max(1, $page - 1),
                        'next' => $page + 1,
                        default => (int) ($input['page'] ?? $page),
                    };
                    break;

                case 'selected':
                case 'matching':
                    $this->state['onlySelected'] = $operation === 'selected';
                    $this->state['page'] = 1;
                    break;

                case 'hidden':
                case 'visible':
                    $this->state['showHidden'] = $operation === 'hidden';
                    $this->state['onlySelected'] = false;
                    $this->state['page'] = 1;
                    break;

                case 'hide':
                case 'show':
                    $this->state['hidden'] = $operation === 'hide'
                        ? [...$this->state['hidden'], ...array_values($affected)]
                        : array_values(array_diff($this->state['hidden'], $affected));
                    break;

                case 'columns':
                    $this->state['order'] = $input['column_order'];
                    $this->state['visible'] = $input['visible_columns'];
                    break;
            }
        }

        if (count($this->state['selected']) > self::MAX_ROW_PREFERENCES
            || count($this->state['hidden']) > self::MAX_ROW_PREFERENCES) {
            throw ValidationException::withMessages([
                'selected_ids' => '每个列表最多记住 2,000 条勾选记录及 2,000 条隐藏记录。',
            ]);
        }

        $this->request->session()->put($this->sessionKey(), $this->state);
    }

    /** @return list<string> */
    public function columns(): array
    {
        return array_values(array_intersect($this->state['order'], $this->state['visible']));
    }

    /** @return LengthAwarePaginator<int, BackendCategory> */
    public function rows(): LengthAwarePaginator
    {
        $query = $this->query();
        $total = $query->toBase()->getCountForPagination();
        $perPage = $this->state['perPage'];
        $lastPage = max(1, (int) ceil($total / $perPage));

        return $query->paginate($perPage, ['*'], 'page', min($this->state['page'], $lastPage), $total);
    }

    /** @return Builder<BackendCategory> */
    public function query(bool $download = false): Builder
    {
        $query = BackendCategory::query();
        if ($this->state['id'] !== null) {
            $query->whereKey($this->state['id']);
        }

        if ($this->state['term'] !== '') {
            $term = strtr($this->state['term'], ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']);
            $query->whereLike('name', '%'.$term.'%');
        }

        if ($this->state['status'] !== null) {
            $query->where('active', $this->state['status'] === 'active');
        }

        if ($this->state['date'] !== null) {
            $query->whereDate('updated_at', $this->state['date']);
        }

        $query = $this->state['showHidden']
            ? $query->whereIn('id', $this->state['hidden'])
            : $query->whereNotIn('id', $this->state['hidden']);

        if ($this->state['onlySelected'] || ($download && $this->state['selected'] !== [])) {
            $query->whereIn('id', $this->state['selected']);
        }

        $query->orderBy($this->state['sort'], $this->state['direction']);
        if ($this->state['sort'] !== 'id') {
            $query->orderBy('id');
        }

        return $query;
    }

    public static function cell(BackendCategory $category, string $column): string
    {
        return match ($column) {
            'id' => (string) $category->id,
            'name' => $category->name,
            'active' => $category->active ? '启用' : '停用',
            'updated_at' => $category->updated_at?->format('Y-m-d H:i:s') ?? '',
            default => throw new InvalidArgumentException('Unknown category column.'),
        };
    }

    private function sessionKey(): string
    {
        return 'backend.categories.'.config('heji.profile').'.'.$this->request->user()?->getAuthIdentifier();
    }
}
