<?php
namespace App\Http\Controllers\Shop\Admin;
use App\Services\Inventory;
use Illuminate\Http\Request;
class OrderController {
/**
 * 改变订单状态
 * 只能设置为已完成或已取消
 */
public function change(Request $r,int $id,Inventory $inventory) {
$d=$r->validate(['status'=>'required|in:' . \App\Support\DbValues::COMPLETED . ',' . \App\Support\DbValues::CANCELLED]); $inventory->orderStatus($id,$d['status'],$r->user()->id); return back();
}
}