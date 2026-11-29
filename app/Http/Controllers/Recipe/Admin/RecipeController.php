<?php
namespace App\Http\Controllers\Recipe\Admin;
use App\Http\Controllers\Common\CatalogController;
use App\Services\Calendar;
use App\Support\Grid;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\{Rule,ValidationException};
class RecipeController
{
    /**
     * 保存食谱调整说明
     */
    public function adjustment(Request $r, int $id)
    {
        $data = $r->validate(['adjustment' => 'present|nullable|string|max:3000']);
        abort_unless(DB::table('recipes')->where('id', $id)->update($data), 404);
        return redirect('/admin/dish/' . $id)->with('ok', __('messages.save_adjust_record_msg'));
    }

/**
 * 显示日历视图
 * 支持月视图和周视图，加载菜单、解冻提示、跳过记录
 */
    public function calendar(Request $r, Calendar $calendar)
    {
        $data = $r->validate(['date' => 'nullable|date_format:Y-m-d', 'view' => 'nullable|in:month,week']);
        $today = CarbonImmutable::today(config('app.timezone'));
        $focus = isset($data['date']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['date']) : $today;
        $mode = $data['view'] ?? 'month';
        [$first, $weekend] = $calendar->prefs();

        if ($mode === 'month') {
            $start = $focus->startOfMonth();
            $dayCount = $start->daysInMonth;
            $previous = $focus->subMonthNoOverflow();
            $next = $focus->addMonthNoOverflow();
        } else {
            $start = $focus->subDays(($focus->isoWeekday() - $first + 7) % 7);
            $dayCount = 7;
            $previous = $focus->subWeek();
            $next = $focus->addWeek();
        }

        $end = $start->addDays($dayCount - 1);
        $leading = ($start->isoWeekday() - $first + 7) % 7;
        $tomorrow = $today->addDay();
        $generateFrom = $start->greaterThan($tomorrow) ? $start : $tomorrow;

        $rows = DB::table('meals as m')->join('recipes as r', 'r.id', '=', 'm.recipe_id')
            ->whereBetween('day', [$start->toDateString(), $end->toDateString()])
            ->select('m.*', 'r.name')
            ->orderByRaw("array_position(ARRAY['" . implode("','", \App\Support\DbValues::SLOTS) . "'"],slot)")
            ->get()->groupBy('day');

        $thaw = DB::table('meals as m')->join('recipe_items as ri', 'ri.recipe_id', '=', 'm.recipe_id')
            ->join('ingredients as i', 'i.id', '=', 'ri.ingredient_id')
            ->whereBetween('day', [$start->toDateString(), $end->toDateString()])
            ->where('storage', \App\Support\DbValues::FROZEN)
            ->select('day', 'i.name')->distinct()->get()->groupBy('day');

        $days = DB::table('meal_days')->whereBetween('day', [$start->toDateString(), $end->toDateString()])->get();
        $skips = $days->where('skipped', true)->pluck('day')->all();
        $origins = $days->whereNotNull('rule_day')->pluck('rule_day', 'day');

        return view('recipe.calendar', compact('mode', 'focus', 'today', 'tomorrow', 'start', 'end', 'dayCount', 'leading',
            'previous', 'next', 'generateFrom', 'rows', 'thaw', 'skips', 'origins', 'first', 'weekend'));
    }

/**
 * 删除资源
 * 受外键保护，被引用时返回错误
 */
    public function delete(string $resource,int $id) {
        try {
            DB::transaction(function() use($resource,$id) {
                if ($resource!=='products') Calendar::lock();
                abort_unless(DB::table($resource)->where('id',$id)->delete(),404);
            });
        } catch(QueryException $e) {
            if ($e->getCode()!=='23503') throw $e;
            throw ValidationException::withMessages(['delete'=>__('messages.record_in_use')]);
        }
        return redirect('/admin/'.$resource)->with('ok',__('messages.record_deleted'));
    }

/**
 * 获取资源字段定义
 * 返回商品、食材、食谱的字段映射
 */
    public static function fields() { 
	return [
        'products'=>['name'=>__('messages.grid_name'),'sku'=>__('messages.grid_sku'),'price'=>__('messages.grid_price'),'active'=>__('messages.grid_active'),'description'=>__('messages.grid_description')],
        'ingredients'=>['name'=>__('messages.grid_ingredient_name'),'unit'=>__('messages.grid_unit'),'notes'=>__('messages.grid_notes'),'weekly'=>__('messages.grid_weekly'),'storable'=>__('messages.grid_storable'),'marinate'=>__('messages.grid_marinate'),'vacuum'=>__('messages.grid_vacuum'),'storage'=>__('messages.grid_storage'),'reserve'=>__('messages.grid_reserve'),'remaining'=>__('messages.grid_remaining')],
        'recipes'=>['name'=>__('messages.grid_recipe_name'),'kind'=>__('messages.grid_kind'),'family'=>__('messages.grid_family'),'method'=>__('messages.grid_method'),'adjustment'=>__('messages.grid_adjustment'),'tasty'=>__('messages.grid_tasty'),'cooked'=>__('messages.grid_cooked')]
    ];
	}
	
    /**
     * 更新食谱标记
     * 好吃/已煮过，标记不好吃时清理未来排期
     */
    public function flags(Request $r, int $id)
    {
        $d = $r->validate(['tasty' => 'required_without:cooked|boolean', 'cooked' => 'required_without:tasty|boolean']);
        DB::transaction(function () use ($id, $d) {
            Calendar::lock();
            DB::table('recipes')->where('id', $id)->lockForUpdate()->firstOrFail();
            DB::table('recipes')->where('id', $id)->update($d);
            if (isset($d['tasty']) && !$d['tasty']) {
                DB::table('meals')->where('recipe_id', $id)->where('day', '>=', today()->toDateString())->delete();
            }
        });
        return back();
    }
	
    /**
     * 显示食谱表单
     * 新增或编辑，加载食材列表和已关联的数量
     */
    public function form(?int $id = null)
    {
        $row = $id ? DB::table('recipes')->where('id', $id)->firstOrFail() : null;
        $items = DB::table('ingredients')->orderBy('name')->get();
        $quantities = $id ? DB::table('recipe_items')->where('recipe_id', $id)->pluck('quantity', 'ingredient_id') : collect();
        return view('recipe.edit', ['resource' => 'recipes', 'fields' => self::fields()['recipes'], 'row' => $row, 'items' => $items, 'quantities' => $quantities]);
    }
	
/**
 * 显示资源表单
 * 新增或编辑，食谱需要加载食材列表
 */
    public function form(string $resource,?int $id=null) {
        $row=$id?DB::table($resource)->where('id',$id)->firstOrFail():null;
        $items=$resource==='recipes'?DB::table('ingredients')->orderBy('name')->get():collect();
        $quantities=$resource==='recipes' && $id?DB::table('recipe_items')->where('recipe_id',$id)->pluck('quantity','ingredient_id'):collect();
        return view('recipe.edit',['resource'=>$resource,'fields'=>self::fields()[$resource],'row'=>$row,'items'=>$items,'quantities'=>$quantities]);
    }

    /**
     * 连续排期
     * 从指定日期开始生成指定天数的菜单
     */
    public function generate(Request $r, Calendar $calendar)
    {
        $d = $r->validate([
            'day' => 'required|date_format:Y-m-d|after_or_equal:' . CarbonImmutable::tomorrow(config('app.timezone'))->toDateString(),
            'length' => 'required|integer|min:1',
            'view' => 'sometimes|in:month,week',
        ], ['day.after_or_equal' => __('messages.schedule_from_tomorrow')]);

        $start = CarbonImmutable::parse($d['day']);
        $days = (int) $d['length'];

        if ($days > 1 + (int) $start->diffInDays(CarbonImmutable::create(9999, 12, 31, 0, 0))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['length' => __('messages.end_date_format')]);
        }

        $calendar->arrange($start, $days, 'shuffle');
        $query = ['date' => $start->toDateString()];
        if (isset($d['view'])) $query['view'] = $d['view'];
        $end = $start->copy()->addDays($days - 1)->toDateString();

        return redirect('/admin/calendar?' . http_build_query($query))->with('ok', __('messages.schedule_updated', ['start' => $start->toDateString(), 'end' => $end]));
    }

/**
 * 显示资源列表
 * 支持分页、排序、导出 CSV
 */
    public function index(Request $r,string $resource) {
        $cols=['id'=>__('messages.grid_id')]+self::fields()[$resource];
        if ($resource==='products') $cols['stock']=__('messages.grid_stock');
        $perm=$resource==='products'?'catalog':$resource;
        $opts=['resource'=>$resource,'csvAllowed'=>$r->user()->can('page',$perm.'.export')];
        foreach (['create'=>'/new','edit'=>'/','delete'=>'/'] as $action=>$suffix) {
            if ($r->user()->can('page',$perm.'.'.$action)) $opts[$action]='/admin/'.$resource.$suffix;
        }
        return Grid::show($r,DB::table($resource),$cols,['products'=>__('messages.grid_products_title'),'ingredients'=>__('messages.grid_ingredients_title'),'recipes'=>__('messages.grid_recipes_title')][$resource],
            $opts);
    }

    /**
     * 显示食谱详情
     * 加载食谱信息和关联的食材
     */
    public function recipe(int $id)
    {
        return view('recipe.recipe', [
            'recipe' => DB::table('recipes')->where('id', $id)->firstOrFail(),
            'items' => DB::table('recipe_items as ri')->join('ingredients as i', 'i.id', '=', 'ri.ingredient_id')
                ->where('recipe_id', $id)->select('i.*', 'ri.quantity')->orderBy('name')->get()
        ]);
    }

    /**
     * 更新食材剩余量
     */
    public function remaining(Request $r)
    {
        $d = $r->validate(['id' => 'required|integer|exists:ingredients,id', 'remaining' => 'required|numeric|decimal:0,3|min:0|max:999999999.999']);
        DB::table('ingredients')->where('id', $d['id'])->update(['remaining' => $d['remaining']]);
        return back()->with('ok', __('messages.remaining_updated'));
    }

    /**
     * 下周补货清单
     * 计算每个食材需要购买的数量
     */
    public function restock(Calendar $calendar)
    {
        $start = $calendar->start(CarbonImmutable::today(config('app.timezone')))->addWeek();
        $end = $start->addDays(6);
        $need = DB::table('meals as m')->join('recipe_items as r', 'r.recipe_id', '=', 'm.recipe_id')
            ->whereBetween('m.day', [$start->toDateString(), $end->toDateString()])
            ->groupBy('r.ingredient_id')->selectRaw('r.ingredient_id,sum(r.quantity) as needed');
        $items = DB::table('ingredients as i')->leftJoinSub($need, 'n', 'i.id', '=', 'n.ingredient_id')
            ->selectRaw('i.*,coalesce(needed,0) as needed,greatest(0,coalesce(needed,0)+CASE WHEN storable THEN reserve ELSE 0 END-remaining) as buy')
            ->where(fn($q) => $q->whereNotNull('n.needed')->orWhere('i.weekly', true)->orWhere('i.storable', true))
            ->orderByDesc('buy')->orderBy('name')->get();
        $days = DB::table('meal_days')->whereBetween('day', [$start->toDateString(), $end->toDateString()])->get();
        $counts = DB::table('meals')->whereBetween('day', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('day,count(*) as n')->groupBy('day')->pluck('n', 'day');
        [, $weekend] = $calendar->prefs();
        $ready = $days->filter(fn($d) => $d->skipped || ($counts[$d->day] ?? 0) === (in_array(CarbonImmutable::parse($d->rule_day ?? $d->day)->isoWeekday(), $weekend, true) ? 4 : 3))->count();
        return view('recipe.restock', compact('start', 'end', 'items', 'ready'));
    }

/**
 * 保存资源
 * 验证字段、处理图片、同步食谱食材、清理失效的排期
 */
    public function save(Request $r,string $resource,?int $id=null) {
        $unique=fn($field)=>Rule::unique($resource,$field)->ignore($id);
        $quantity='required|numeric|decimal:0,3|between:0,999999999.999';
        $rules=match($resource) {
            'products'=>['name'=>'required|string|max:120','sku'=>['required','alpha_dash:ascii','max:48',$unique('sku')],'price'=>'required|numeric|decimal:0,2|between:0,9999999999.99','active'=>'required|boolean','description'=>'nullable|string|max:3000',
                'photo'=>['nullable','file','max:2048','extensions:jpg,jpeg,png','mimes:jpg,jpeg,png','dimensions:max_width=3000,max_height=3000']],
            'ingredients'=>['name'=>['required','string','max:100',$unique('name')],'unit'=>'required|string|max:16','notes'=>'nullable|string|max:3000','storage'=>'required|in:' . \App\Support\DbValues::STORAGE_LIST,'reserve'=>$quantity,'remaining'=>$quantity]+array_fill_keys(['weekly','storable','marinate','vacuum'],'required|boolean'),
            'recipes'=>['name'=>['required','string','max:120',$unique('name')],'kind'=>['required',Rule::in(\App\Services\MenuSolver::SLOTS)],'family'=>'required|string|max:32','method'=>'required|string|max:20000','adjustment'=>'nullable|string|max:3000','tasty'=>'required|boolean','cooked'=>'required|boolean','amount'=>'required|array|max:500','amount.*'=>'nullable|numeric|decimal:0,3|gt:0|max:999999999.999'],
        };
        $d=$r->validate($rules); $amount=[];
        if ($resource==='products' && $r->hasFile('photo')) {
            $image=@imagecreatefromstring(file_get_contents($r->file('photo')->getRealPath()));
            if (!$image) throw ValidationException::withMessages(['photo'=>__('messages.image_unreadable')]);
            ob_start(); imagepng($image); $bytes=ob_get_clean(); $name=hash('sha256',$bytes);
            if (!Storage::disk('local')->put('products/'.$name.'.png',$bytes)) throw new \RuntimeException(__('messages.image_save_failed'));
            $d['photo']=$name;
        } else unset($d['photo']);
        if ($resource==='recipes') {
            $families=match($d['kind']) {\App\Support\DbValues::MEAT=>config('heji.meats'),\App\Support\DbValues::VEG=>config('heji.vegetables'),\App\Support\DbValues::WEEKEND_OTHER=>config('heji.extras'),default=>[\App\Support\DbValues::SOUP]};
            if (!in_array($d['family'],$families,true)) throw ValidationException::withMessages(['family'=>__('messages.family_mismatch')]);
            $amount=array_filter($d['amount'],fn($v)=>$v!==null); unset($d['amount']);
            if (!$amount || collect(array_keys($amount))->contains(fn($k)=>!ctype_digit((string)$k)) ||
                DB::table('ingredients')->whereIn('id',array_keys($amount))->count()!==count($amount)) throw ValidationException::withMessages(['amount'=>__('messages.amount_select')]);
            if (in_array($d['kind'],[\App\Support\DbValues::MEAT,\App\Support\DbValues::VEG],true) && !DB::table('ingredients')->whereIn('id',array_keys($amount))->where('name',$d['family'])->exists())
                throw ValidationException::withMessages(['amount'=>__('messages.amount_include_family')]);
        }
        DB::transaction(function() use($id,$resource,$d,$amount) {
            if ($resource!=='products') Calendar::lock();
            if ($id) {
                $old=DB::table($resource)->where('id',$id)->lockForUpdate()->firstOrFail();
                if ($resource==='ingredients' && ($old->unit!==$d['unit'] || $old->name!==$d['name']) && DB::table('recipe_items')->where('ingredient_id',$id)->exists())
                    throw ValidationException::withMessages(['unit'=>__('messages.unit_used')]);
                DB::table($resource)->where('id',$id)->update($d);
            } else $id=DB::table($resource)->insertGetId($d);
            if ($resource==='recipes') {
                $oldItems=DB::table('recipe_items')->where('recipe_id',$id)->orderBy('ingredient_id')->pluck('ingredient_id')->all();
                $newItems=array_map('intval',array_keys($amount)); sort($newItems);
                $invalidates=isset($old) && (!$d['tasty'] || $old->kind!==$d['kind'] || $old->family!==$d['family'] || $oldItems!==$newItems);
                DB::table('recipe_items')->where('recipe_id',$id)->delete();
                foreach ($amount as $ingredient=>$qty) DB::table('recipe_items')->insert(['recipe_id'=>$id,'ingredient_id'=>$ingredient,'quantity'=>$qty]);
                if ($invalidates) DB::table('meals')->where('recipe_id',$id)->where('day','>=',today()->toDateString())->delete();
            }
        });
        return redirect('/admin/'.$resource)->with('ok',__('messages.saved_msg'));
    }

    /**
     * 保存日历设置
     * 设置每周首日和周末规则，重新排版受影响的日期
     */
    public function settings(Request $r, Calendar $calendar)
    {
        $d = $r->validate(['first' => 'required|integer|between:1,7', 'weekend' => 'sometimes|array|max:7', 'weekend.*' => 'integer|distinct|between:1,7']);
        DB::transaction(function () use ($d, $calendar) {
            Calendar::lock();
            [$oldFirst, $oldWeekend] = $calendar->prefs();
            $weekend = array_map('intval', $d['weekend'] ?? []);
            sort($weekend);
            sort($oldWeekend);
            if ($oldFirst === (int) $d['first'] && $oldWeekend === $weekend) return;
            DB::table('settings')->where('key', 'first_day')->update(['value' => (string) $d['first']]);
            DB::table('settings')->where('key', 'weekend')->update(['value' => json_encode($weekend)]);
            $first = CarbonImmutable::tomorrow(config('app.timezone'));
            $last = DB::table('meal_days')->where('day', '>=', $first->toDateString())->max('day');
            if ($last) $calendar->arrange($first, 1 + (int) $first->diffInDays(CarbonImmutable::parse($last)), 'settings');
        });
        return back()->with('ok', __('messages.calendar_rules_saved'));
    }

    /**
     * 今天没煮
     * 将今天的菜单顺延到明天
     */
    public function skip(Request $r, Calendar $calendar)
    {
        $today = CarbonImmutable::today(config('app.timezone'));
        $r->validate(['day' => 'required|date_format:Y-m-d|in:' . $today->toDateString()]);
        $moved = $calendar->skipDay($today);
        return back()->with('ok', $moved ? __('messages.marked_not_cooked_moved') : __('messages.marked_not_cooked_no_move'));
    }

    /**
     * 交换菜式
     * 交换两个日期的菜单
     */
    public function swap(Request $r, Calendar $calendar)
    {
        $d = $r->validate(['from' => 'required|integer', 'to' => 'required|integer|different:from']);
        $calendar->swap($d['from'], $d['to']);
        return back()->with('ok', __('messages.dishes_swapped'));
    }
}