<?php

namespace App\Domain\Institution\Http\Controllers;

use App\Domain\Finance\Models\Plan;
use App\Domain\Institution\Tenancy\TenantManager;
use App\Domain\Platform\Models\PlatformPayment;
use App\Domain\Platform\Models\PlatformSetting;
use App\Domain\Platform\Services\PlanLimitService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function __construct(
        protected PlanLimitService $planLimitService
    ) {}

    /**
     * Display the institution's subscription, quota usage, available plans, and payment history.
     */
    public function index(Request $request): Response|JsonResponse
    {
        $user = $request->user();

        if (! $user->can('institution:manage-subscription') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to manage institution subscription and billing.');
        }

        $institution = app(TenantManager::class)->getTenant() ?? $user->institution;

        if (! $institution) {
            abort(403, 'No active institution found.');
        }

        $usage = $this->planLimitService->getUsageSummary($institution);
        $plans = Plan::where('is_active', true)->orderBy('sort_order')->get();
        $payments = PlatformPayment::where('institution_id', $institution->id)
            ->latest('paid_at')
            ->limit(25)
            ->get();

        $support = [
            'phone' => PlatformSetting::get('support_phone', '+251 91 123 4567'),
            'email' => PlatformSetting::get('support_email', 'salam@beyan.io'),
            'telegram' => PlatformSetting::get('support_telegram', '@beyan_academy'),
        ];

        $payload = [
            'institution' => $institution,
            'usage' => $usage,
            'plans' => $plans,
            'payments' => $payments,
            'support' => $support,
        ];

        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return Inertia::render('Billing/Index', $payload);
    }

    /**
     * Tenant-scoped printable receipt for an institution's own subscription payment.
     */
    public function receipt(Request $request, string $paymentId): HttpResponse
    {
        $user = $request->user();

        if (! $user->can('institution:manage-subscription') && ! $user->isOwner()) {
            abort(403, 'Unauthorized to access subscription receipts.');
        }

        $institution = app(TenantManager::class)->getTenant() ?? $user->institution;

        $payment = PlatformPayment::with(['institution', 'subscription.plan'])
            ->where('institution_id', $institution->id)
            ->findOrFail($paymentId);

        $html = view('platform.receipt', [
            'payment' => $payment,
            'institution' => $payment->institution,
            'subscription' => $payment->subscription,
        ])->render();

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
