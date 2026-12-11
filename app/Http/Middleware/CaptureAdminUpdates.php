<?php
namespace App\Http\Middleware;

use App\Services\AdminUpdateVersions;
use Closure;
use Illuminate\Http\Request;

class CaptureAdminUpdates
{
    public function handle(Request $request, Closure $next)
    {
        // Capture before the controller reads its records, so a change during
        // rendering can still be detected when the browser subscribes.
        if (!$request->expectsJson()) {
            try { $request->attributes->set('admin_update_versions', app(AdminUpdateVersions::class)->snapshot()); }
            catch (\Throwable $error) { /* The admin page remains usable if cache is unavailable. */ }
        }
        return $next($request);
    }
}
