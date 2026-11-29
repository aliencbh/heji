<?php
namespace App\Http\Controllers\Common;
use App\Models\User;
use App\Support\Events;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Hash};
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
class AccessController {
/**
 * 显示登录或注册表单
 * 根据当前 URL 判断显示哪个表单
 */
    public function form(Request $r) { return view('common.access',['register'=>$r->is('register')]); }

/**
 * 处理用户登录
 * 验证邮箱密码、轮换会话、记录登录事件
 */
    public function login(Request $r) {
        $d=$r->validate(['email'=>'required|email|max:254','password'=>'required|string|max:256']);
        $d['email']=mb_strtolower($d['email']);
        if (!Auth::attempt($d)) {
            Events::record('login.failed');
            throw ValidationException::withMessages(['email'=>__('messages.invalid_credentials')]);
        }
        $r->session()->regenerate(); Events::record('login.success');
        return redirect()->intended('/admin');
    }

/**
 * 处理用户登出
 * 清除认证、销毁会话、记录登出事件
 */
    public function logout(Request $r) {
        Events::record('logout'); Auth::logout(); $r->session()->invalidate(); $r->session()->regenerateToken();
        return redirect('/login');
    }

/**
 * 处理用户注册
 * 验证信息、创建账号、自动登录并跳转后台
 */
    public function register(Request $r) {
        if (is_string($r->input('email'))) $r->merge(['email'=>mb_strtolower($r->input('email'))]);
        $d=$r->validate(['name'=>'required|string|max:100','email'=>'required|email|max:254|unique:users','password'=>['required','confirmed','max:72',Password::min(8)->letters()->numbers()]]);
        if (strlen($d['password'])>72) throw ValidationException::withMessages(['password'=>__('messages.password_utf8_max')]);
        $u=DB::transaction(fn()=>User::create(['name'=>$d['name'],'email'=>$d['email'],'password'=>Hash::make($d['password'])]));
        Auth::login($u); $r->session()->regenerate();
        Events::record('account.registered');
        return redirect('/admin');
    }
}