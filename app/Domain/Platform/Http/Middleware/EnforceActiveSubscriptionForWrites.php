<?php

namespace App\Domain\Platform\Http\Middleware;

use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Platform\Services\PlanLimitService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceActiveSubscriptionForWrites
{
    /**
     * GET routes that exist strictly to open a create/edit/entry form and should
     * trigger the renewal modal when the institution is in read-only mode.
     *
     * @var array<int, string>
     */
    protected const WRITE_FORM_ROUTE_NAMES = [
        'students.create',
        'students.edit',
        'hifz.fast-entry',
        'fast-entry',
        'qaida.fast-entry',
    ];

    /**
     * GET URL paths (for unnamed fast-entry aliases) that open write forms.
     *
     * @var array<int, string>
     */
    protected const WRITE_FORM_PATHS = [
        'fast-entry',
        'fast-entery',
        'fast_entry',
        'fastentry',
    ];

    /**
     * Non-GET tenant routes that remain allowed in read-only mode (harmless UI actions).
     *
     * @var array<int, string>
     */
    protected const ALLOWED_MUTATION_ROUTES = [
        'announcements.dismiss',
    ];

    public function __construct(
        protected TenantManager $tenantManager,
        protected PlanLimitService $planLimitService
    ) {}

    /**
     * Enforce read-only access when the tenant institution's subscription has ended.
     * Users can still browse and view all data, but creating, editing, or deleting
     * records is blocked and prompts the payment renewal modal.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $institution = $this->tenantManager->getTenant() ?? $request->user()?->institution;

        if (! $institution || ! $this->planLimitService->isSubscriptionEnded($institution)) {
            return $next($request);
        }

        if (! $this->isWriteAttempt($request)) {
            return $next($request);
        }

        $usage = $this->planLimitService->getUsageSummary($institution);

        $message = 'Your subscription has ended. Your workspace is in read-only mode — please renew your subscription to create or edit records.';

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => $message,
                'code' => 'SUBSCRIPTION_EXPIRED_READ_ONLY',
                'subscription_expired' => true,
                'plan_name' => $usage['plan_name'],
                'ends_at' => $usage['ends_at'],
                'support' => $usage['support'],
            ], 402);
        }

        $paywallPayload = [
            'message' => $message,
            'plan_name' => $usage['plan_name'],
            'ends_at' => $usage['ends_at'],
            'support' => $usage['support'],
            'triggered_at' => now()->timestamp,
        ];

        $previous = url()->previous();
        $fallback = route('dashboard');
        $target = ($previous && $previous !== $request->fullUrl()) ? $previous : $fallback;

        return redirect()->to($target)
            ->with('subscription_paywall', $paywallPayload);
    }

    /**
     * Determine whether the incoming request attempts to create, edit, or delete data.
     */
    protected function isWriteAttempt(Request $request): bool
    {
        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            foreach (self::ALLOWED_MUTATION_ROUTES as $allowedRoute) {
                if ($request->routeIs($allowedRoute)) {
                    return false;
                }
            }

            return true;
        }

        foreach (self::WRITE_FORM_ROUTE_NAMES as $writeRoute) {
            if ($request->routeIs($writeRoute)) {
                return true;
            }
        }

        $path = trim($request->path(), '/');

        return in_array($path, self::WRITE_FORM_PATHS, true);
    }
}
