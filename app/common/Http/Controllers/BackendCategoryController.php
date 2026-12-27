<?php

namespace App\common\Http\Controllers;

use App\common\Http\Requests\BackendCategoryRequest;
use App\common\Http\Requests\BackendCategoryTableRequest;
use App\common\Models\BackendCategory;
use App\common\Services\BackendCategoryTable;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class BackendCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $table = new BackendCategoryTable($request);

        return view('common::backend.categories.index', [
            ...$this->viewData($request),
            'table' => $table,
            'rows' => $table->rows(),
        ]);
    }

    public function table(BackendCategoryTableRequest $request): RedirectResponse
    {
        (new BackendCategoryTable($request))->apply($request->validated());

        return $this->backToList($request);
    }

    public function download(BackendCategoryTableRequest $request): StreamedResponse
    {
        $table = new BackendCategoryTable($request);
        $table->apply([...$request->validated(), 'operation' => 'selection']);
        $columns = $table->columns();

        return response()->streamDownload(static function () use ($table, $columns): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new RuntimeException('Unable to open CSV output.');
            }

            try {
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, array_map(static fn (string $column): string => BackendCategoryTable::COLUMNS[$column], $columns), escape: '');

                foreach ($table->query(download: true)->cursor() as $category) {
                    $row = array_map(static function (string $column) use ($category): string {
                        $text = BackendCategoryTable::cell($category, $column);

                        return preg_match('/^(?:[\t\r\n]|[\p{Z}\p{C}]*[=+\-@＝＋－＠])/u', $text) === 1 ? "'".$text : $text;
                    }, $columns);
                    fputcsv($output, $row, escape: '');
                }
            } finally {
                fclose($output);
            }
        }, 'categories.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function create(Request $request): View
    {
        return view('common::backend.categories.form', [
            ...$this->viewData($request),
            'category' => new BackendCategory(['active' => true]),
        ]);
    }

    public function store(BackendCategoryRequest $request): RedirectResponse
    {
        BackendCategory::query()->create($request->validated());

        return $this->backToList($request)->with('category_status', '已新增分类。');
    }

    public function edit(Request $request, string $category): View
    {
        return view('common::backend.categories.form', [
            ...$this->viewData($request),
            'category' => $this->findCategory($category),
        ]);
    }

    public function update(BackendCategoryRequest $request, string $category): RedirectResponse
    {
        $this->findCategory($category)->update($request->validated());

        return $this->backToList($request)->with('category_status', '已更新分类。');
    }

    public function confirmDeletion(Request $request, string $category): View
    {
        $record = $this->findCategory($category);
        $data = $this->viewData($request);

        return view('common::backend.categories.delete', [
            ...$data,
            'category' => $record,
            'deleteUrl' => URL::temporarySignedRoute(
                $data['categoryRoute'].'destroy',
                now()->addMinutes(10),
                ['category' => $record->getKey(), 'confirmed_by' => $request->user()?->getAuthIdentifier(), 'confirmed_profile' => config('heji.profile')],
                absolute: false,
            ),
        ]);
    }

    public function destroy(Request $request, string $category): RedirectResponse
    {
        abort_unless($request->query('confirmed_by') === (string) $request->user()?->getAuthIdentifier()
            && $request->query('confirmed_profile') === config('heji.profile'), 403);
        $this->findCategory($category)->delete();

        return $this->backToList($request)->with('category_status', '已删除分类。');
    }

    private function findCategory(string $id): BackendCategory
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);

        return BackendCategory::query()->findOrFail($key);
    }

    /** @return array{siteName: string, homeRoute: string, categoryRoute: string} */
    private function viewData(Request $request): array
    {
        $module = Str::before((string) $request->route()?->getName(), '.');
        $site = match ($module) {
            'shop' => '店铺后台',
            'stock' => '库存后台',
            'recipe' => '食谱后台',
            default => throw new LogicException('Category route is missing its backend module.'),
        };

        return ['siteName' => $site, 'homeRoute' => $module.'.backend.home',
            'categoryRoute' => $module.'.backend.categories.'];
    }

    private function backToList(Request $request): RedirectResponse
    {
        return redirect()->route($this->viewData($request)['categoryRoute'].'index', status: 303);
    }
}
