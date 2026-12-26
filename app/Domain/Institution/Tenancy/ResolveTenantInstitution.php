<?php

namespace App\Domain\Institution\Tenancy;

use App\Domain\Platform\Models\PlatformSetting;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantInstitution
{
    public function __construct(
        protected TenantManager $tenantManager
    ) {}

    /**
     * Handle an incoming request for tenant-scoped routes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        // Platform Staff (Super Admin or Support) operating outside any institution
        // must never enter tenant routes with an empty/non-strict TenantManager.
        if (empty($user->institution_id) && $user->isPlatformStaff()) {
            $this->tenantManager->clear();
            app(PermissionRegistrar::class)->setPermissionsTeamId(null);
            $request->attributes->set('is_platform_admin', true);

            if ($request->wantsJson()) {
                abort(403, 'Platform staff must impersonate an institution to access tenant endpoints.');
            }

            return redirect()->route('platform.overview');
        }

        $institution = $user->institution;

        if (! $institution) {
            abort(403, 'User does not belong to any institution.');
        }

        $freshStatus = $institution->fresh()?->status ?? $institution->status;

        if ($freshStatus === 'suspended' || $freshStatus === 'inactive') {
            $reason = $freshStatus === 'suspended'
                ? 'Institution subscription is suspended. Please contact support.'
                : 'Institution account is inactive.';

            if ($request->wantsJson() || $request->routeIs('billing.suspended')) {
                abort(403, $reason);
            }

            return Inertia::render('Billing/Suspended', [
                'institution' => [
                    'id' => $institution->id,
                    'name' => $institution->name,
                    'status' => $freshStatus,
                    'subscription_plan' => $institution->subscription_plan,
                    'subscription_ends_at' => $institution->subscription_ends_at?->toDateString(),
                    'currency' => $institution->currency,
                ],
                'support' => [
                    'phone' => PlatformSetting::get('support_phone', '+251 91 100 0000'),
                    'email' => PlatformSetting::get('support_email', 'salam@beyan.io'),
                    'telegram' => PlatformSetting::get('support_telegram', '@beyan_academy'),
                ],
                'reason' => $reason,
            ])->toResponse($request)->setStatusCode(403);
        }

        $this->tenantManager->setTenant($institution);
        $this->tenantManager->setStrict(true);

        // Sync Spatie team context with current tenant
        app(PermissionRegistrar::class)->setPermissionsTeamId($institution->id);

        if (! $request->session()->has('locale') && empty($user->locale) && $institution->locale && in_array($institution->locale, ['en', 'am', 'om', 'ar'], true)) {
            app()->setLocale($institution->locale);
        }

        $request->attributes->set('tenant', $institution);

        return $next($request);
    }
}
