<?php

namespace App\Domain\Platform\Http\Middleware;

use App\Domain\Auth\Models\User;
use App\Domain\Institution\Models\Institution;
use App\Domain\Institution\Tenancy\TenantManager;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

class CheckImpersonationExpiry
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $impersonatorId = $request->session()->get('impersonator_id');

        if (! $impersonatorId) {
            return $next($request);
        }

        $expiresAt = (int) $request->session()->get('impersonation_expires_at');

        if ($expiresAt > 0 && Carbon::now()->timestamp >= $expiresAt) {
            $instId = $request->session()->get('impersonated_institution_id');

            if ($instId && ($inst = Institution::withTrashed()->find($instId))) {
                $inst->recordAudit('impersonation_expired', null, [
                    'admin_id' => $impersonatorId,
                    'expired_at' => Carbon::now()->toIso8601String(),
                ]);
            }

            $request->session()->forget([
                'impersonator_id',
                'impersonator_name',
                'impersonated_institution_id',
                'impersonated_user_id',
                'impersonation_reason',
                'impersonation_expires_at',
            ]);

            app(TenantManager::class)->clear();
            app(PermissionRegistrar::class)->setPermissionsTeamId(null);

            if ($origAdmin = User::withoutInstitutionScope()->find($impersonatorId)) {
                Auth::login($origAdmin);
                $request->session()->regenerate();
            } else {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => __('Support impersonation session has expired.'),
                ], 401);
            }

            return redirect()->route('platform.overview')
                ->with('error', __('Support impersonation session expired after 30 minutes.'));
        }

        return $next($request);
    }
}
