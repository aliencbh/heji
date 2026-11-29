<?php
namespace App\Http\Controllers\Stock\Admin;
use App\Services\Inventory;
use App\Support\Grid;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class StockController {
/**
 * 采购列表
 * 管理员查看所有采购记录
 */
    public function purchases(Request $r) {
        return Grid::show($r,DB::table('purchases'),['id'=>__('messages.grid_purchase_id'),'product_id'=>__('messages.grid_product_id'),'quantity'=>__('messages.grid_quantity'),'note'=>__('messages.grid_note'),'status'=>__('messages.grid_status'),'created_at'=>__('messages.grid_purchase_time')],__('messages.grid_purchase_title'),['actions'=>$r->user()->can('page','purchase.manage.update')?'purchases':null,'csvAllowed'=>$r->user()->can('page','purchase.manage.export')]);
    }
/**
 * 改变采购状态
 * 只能设置为已收货或已取消
 */
    public function change(Request $r,int $id,Inventory $inventory) {
        $d=$r->validate(['status'=>'required|in:' . \App\Support\DbValues::RECEIVED . ',' . \App\Support\DbValues::CANCELLED]); $inventory->purchaseStatus($id,$d['status'],$r->user()->id); return back();
    }
/**
 * 手工调整库存
 * 必须记录原因，保存到流水表
 */
    public function adjust(Request $r,Inventory $inventory) {
        $d=$r->validate(['product_id'=>'required|integer|exists:products,id','delta'=>'required|integer|not_in:0|between:-1000000,1000000','reason'=>'required|string|max:160']);
        DB::transaction(fn()=>$inventory->move($d['product_id'],$d['delta'],$d['reason'],$r->user()->id)); return back()->with('ok',__('messages.stock_move_recorded'));
    }
/**
 * 库存流水历史
 * 显示所有库存变动记录
 */
    public function history(Request $r) {
        return Grid::show($r,DB::table('movements'),['id'=>__('messages.grid_movement_id'),'product_id'=>__('messages.grid_product'),'delta'=>__('messages.grid_delta'),'reason'=>__('messages.grid_reason'),'user_id'=>__('messages.grid_actor'),'created_at'=>__('messages.grid_move_time')],__('messages.grid_movements_title'),['csvAllowed'=>$r->user()->can('page','stock.history.export')]);
    }
}