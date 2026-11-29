<?php
namespace App\Http\Controllers\Common;
use App\Support\Events;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Gate};
use Illuminate\Validation\Rule;
class RoleController {
/**
 * 分配角色给用户
 * 根据邮箱查找用户，更新或移除成员关系
 */
    public function assign(Request $r) {
        $d=$r->validate(['email'=>'required|email|exists:users,email','role'=>'nullable|integer|exists:roles,id']);
        $site=$r->attributes->get('site');
        DB::transaction(function() use($d,$site) {
            $user=DB::table('users')->where('email',$d['email'])->lockForUpdate()->firstOrFail();
            abort_if($user->developer,403);
            $key=['user_id'=>$user->id,'site'=>$site];
            if (!empty($d['role'])) {
                abort_if(DB::table('roles')->where('id',$d['role'])->value('name')===\App\Support\DbValues::DEV_ROLE,403);
                DB::table('memberships')->updateOrInsert($key,['role_id'=>$d['role']]);
            } else DB::table('memberships')->where($key)->delete();
            Events::record('roles.assigned',$site.' / '.$user->id);
        }); return back()->with('ok',__('messages.site_role_updated'));
    }

/**
 * 创建新角色
 */
    public function create(Request $r) {
        $d=$r->validate(['name'=>'required|string|max:64|unique:roles']);
        DB::table('roles')->insert($d); return back();
    }

/**
 * 删除角色
 * 开发员角色不可删除，有成员关联时拒绝删除
 */
    public function delete(int $id) {
        DB::transaction(function() use($id) {
            $role=DB::table('roles')->where('id',$id)->lockForUpdate()->firstOrFail();
            abort_if($role->name===\App\Support\DbValues::DEV_ROLE || DB::table('memberships')->where('role_id',$id)->exists(),422,__('messages.role_transfer_first'));
            DB::table('roles')->delete($id); Events::record('roles.deleted',$role->name);
        }); return back();
    }

/**
 * 显示角色列表
 * 加载角色、权限分配、权限分组
 */
    public function index() {
        return view('common.roles',['roles'=>DB::table('roles')->orderBy('id')->get(),'grants'=>DB::table('grants')->where('site',request()->attributes->get('site'))->get()->groupBy('role_id'),'groups'=>config('heji.groups.'.request()->attributes->get('site'))]);
    }

/**
 * 保存角色权限
 * 替换指定角色在当前站点的所有权限
 */
    public function save(Request $r) {
        $site=$r->attributes->get('site');
        $pages=array_merge(...array_values(config('heji.groups.'.$site)));
        $d=$r->validate(['role'=>'required|integer|exists:roles,id','pages'=>'sometimes|array','pages.*'=>[Rule::in(array_keys($pages))]]);
        DB::transaction(function() use($d,$site) {
            $role=DB::table('roles')->where('id',$d['role'])->lockForUpdate()->firstOrFail();
            abort_if($role->name===\App\Support\DbValues::DEV_ROLE,403);
            DB::table('grants')->where('role_id',$role->id)->where('site',$site)->delete();
            foreach (array_unique($d['pages']??[]) as $page) DB::table('grants')->insert(['role_id'=>$role->id,'site'=>$site,'page'=>$page]);
            Events::record('roles.permissions',$site.' / '.$role->name);
        });
        return back()->with('ok',__('messages.permissions_saved'));
    }
}