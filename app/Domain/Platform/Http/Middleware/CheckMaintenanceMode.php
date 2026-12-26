<?php

namespace App\Domain\Platform\Http\Middleware;

use App\Domain\Platform\Models\PlatformSetting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class CheckMaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        // Always allow healthcheck, platform admin routes, auth login/logout, and locale switching
        if (
            $request->is('up') ||
            $request->is('platform*') ||
            $request->is('login') ||
            $request->is('logout') ||
            $request->is('locale*')
        ) {
            return $next($request);
        }

        $user = $request->user();
        if ($user && $user->isPlatformStaff()) {
            return $next($request);
        }

        if (! Schema::hasTable('platform_settings')) {
            return $next($request);
        }

        $maintenanceEnabled = (bool) PlatformSetting::get('maintenance_mode', false);

        if ($maintenanceEnabled) {
            $message = (string) PlatformSetting::get(
                'maintenance_message',
                'Beyan is currently undergoing scheduled maintenance. Please check back shortly.'
            );

            if ($request->wantsJson()) {
                return response()->json(['message' => $message], 503);
            }

            abort(503, $message);
        }

        return $next($request);
    }
}
