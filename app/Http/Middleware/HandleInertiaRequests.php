<?php

namespace App\Http\Middleware;

use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Platform\Models\PlatformAnnouncement;
use App\Domain\Platform\Services\PlanLimitService;
use App\Support\DirectionHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'impersonation' => function () use ($request) {
                if (! $request->hasSession() || ! $request->session()->get('impersonator_id')) {
                    return null;
                }

                $expiresAt = (int) $request->session()->get('impersonation_expires_at');
                $currentTenant = app(TenantManager::class)->getTenant() ?? $request->user()?->institution;

                return [
                    'active' => true,
                    'institution_id' => $request->session()->get('impersonated_institution_id'),
                    'institution_name' => $currentTenant?->name,
                    'reason' => $request->session()->get('impersonation_reason'),
                    'impersonator_name' => $request->session()->get('impersonator_name'),
                    'expires_at' => $expiresAt,
                    'minutes_remaining' => max(0, (int) ceil(($expiresAt - Carbon::now()->timestamp) / 60)),
                ];
            },
            'announcement' => function () use ($request) {
                $user = $request->user();
                $currentTenant = app(TenantManager::class)->getTenant();

                if (! $currentTenant || ! $user) {
                    return null;
                }

                $matching = PlatformAnnouncement::active()
                    ->whereDoesntHave('dismissals', fn ($q) => $q->where('user_id', $user->id))
                    ->latest()
                    ->get()
                    ->first(fn (PlatformAnnouncement $a) => $a->matchesTarget($currentTenant->mode, $currentTenant->subscription_plan));

                if (! $matching) {
                    return null;
                }

                return [
                    'id' => $matching->id,
                    'title' => $matching->title,
                    'body' => $matching->body,
                ];
            },
            'auth' => function () use ($request) {
                $user = $request->user();

                if (! $user) {
                    return [
                        'user' => null,
                        'roles' => [],
                        'permissions' => [],
                    ];
                }

                return [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $user->phone,
                        'role' => $user->role,
                        'is_owner' => $user->isOwner(),
                        'is_platform_super_admin' => $user->isPlatformSuperAdmin(),
                        'is_platform_support' => $user->isPlatformSupport(),
                        'is_platform_staff' => $user->isPlatformStaff(),
                    ],
                    'roles' => $user->getRoleNames()->values()->all(),
                    'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
                ];
            },
            'tenant' => function () {
                $currentTenant = app(TenantManager::class)->getTenant();

                if (! $currentTenant) {
                    return null;
                }

                $usage = app(PlanLimitService::class)->getUsageSummary($currentTenant);

                return [
                    'id' => $currentTenant->id,
                    'name' => $currentTenant->name,
                    'slug' => $currentTenant->slug,
                    'mode' => $currentTenant->mode,
                    'timezone' => $currentTenant->timezone,
                    'currency' => $currentTenant->currency,
                    'locale' => $currentTenant->locale,
                    'status' => $currentTenant->status,
                    'subscription_plan' => $currentTenant->subscription_plan,
                    'subscription_ends_at' => $currentTenant->subscription_ends_at?->toDateString(),
                    'subscription' => $usage,
                ];
            },
            'i18n' => function () {
                $locale = app()->getLocale();

                return [
                    'locale' => $locale,
                    'direction' => DirectionHelper::forLocale($locale),
                    'translations' => trans('app') ?: [],
                    'supportedLocales' => [
                        ['code' => 'en', 'name' => 'English', 'native' => 'English', 'dir' => 'ltr'],
                        ['code' => 'am', 'name' => 'Amharic', 'native' => 'አማርኛ', 'dir' => 'ltr'],
                        ['code' => 'om', 'name' => 'Afaan Oromoo', 'native' => 'Afaan Oromoo', 'dir' => 'ltr'],
                        ['code' => 'ar', 'name' => 'Arabic', 'native' => 'العربية', 'dir' => 'rtl'],
                    ],
                ];
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
                'subscription_paywall' => fn () => $request->session()->get('subscription_paywall'),
            ],
            'ziggy' => fn () => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
        ];
    }
}
