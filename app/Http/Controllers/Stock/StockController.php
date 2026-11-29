<?php
namespace App\Http\Controllers\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class StockController {
/**
 * 库存前台首页
 * 显示可采购的商品列表和自己的采购记录
 */
    public function front(Request $r) {
        return view('stock.stock',['products'=>DB::table('products')->where('active',true)->orderBy('name')->get(),'mine'=>DB::table('purchases')->where('user_id',$r->user()->id)->orderByDesc('id')->paginate(10)]);
    }
/**
 * 创建采购申请
 * 使用 client_ref 防止重复提交
 */
    public function create(Request $r) {
        $d=$r->validate(['client_ref'=>'required|uuid','product_id'=>'required|integer|exists:products,id','quantity'=>'required|integer|between:1,1000000','note'=>'nullable|string|max:500']);
        abort_unless(DB::table('products')->where('id',$d['product_id'])->value('active'),422);
        DB::transaction(function() use ($r,$d) {
            $actor=$r->user()->id;
            DB::table('users')->where('id',$actor)->lockForUpdate()->firstOrFail();
            if (!DB::table('purchases')->where('user_id',$actor)->where('client_ref',$d['client_ref'])->exists())
                DB::table('purchases')->insert($d+['user_id'=>$actor]);
        });
        return back()->with('ok',__('messages.purchase_submitted'));
    }
}