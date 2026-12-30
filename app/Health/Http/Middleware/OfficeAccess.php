<?php
namespace App\Health\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class OfficeAccess
{
    public function handle(Request $request, Closure $next)
    {
        $password=(string)config('rui_health.office_password');
        if ($password==='') {
            // 本机开发可不配置密码；非本机或正式环境默认拒绝访问。
            if (!(app()->environment('testing') || (app()->environment('local') && in_array($request->ip(),['127.0.0.1','::1'],true)))) {
                abort(503,'请配置 OFFICE_PASSWORD，正式环境使用 HTTPS。');
            }
        } elseif (!hash_equals((string)config('rui_health.office_user'),(string)$request->getUser())
            || !hash_equals($password,(string)$request->getPassword())) {
            return response('需要内部管理员身份验证',401,['WWW-Authenticate'=>'Basic realm="Ruizun Office"','Cache-Control'=>'no-store']);
        }
        $response=$next($request);
        $response->headers->set('Cache-Control','no-store, private');
        $response->headers->set('X-Content-Type-Options','nosniff');
        return $response;
    }
}
