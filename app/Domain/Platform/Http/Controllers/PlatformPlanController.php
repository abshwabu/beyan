<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Finance\Models\Plan;
use App\Domain\Institution\Audit\Models\AuditLog;
use App\Domain\Institution\Models\Institution;
use App\Domain\Platform\Models\Subscription;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PlatformPlanController extends Controller
{
    /**
     * Display listing of all subscription plans.
     */
    public function index(): Response
    {
        $plans = Plan::orderBy('sort_order')->get();

        return Inertia::render('Platform/Plans/Index', [
            'plans' => $plans,
        ]);
    }

    /**
     * Show plan creation form.
     */
    public function create(): Response
    {
        return Inertia::render('Platform/Plans/Create');
    }

    /**
     * Store newly created plan.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name'))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:plans,slug'],
            'monthly_price_major' => ['required', 'numeric', 'min:0'],
            'yearly_price_major' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:10'],
            'student_limit' => ['nullable', 'integer', 'min:1'],
            'user_limit' => ['nullable', 'integer', 'min:1'],
            'features' => ['nullable', 'array'],
            'badge' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
            'sort_order' => ['integer'],
        ]);

        $plan = Plan::create([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'monthly_price' => (int) round($validated['monthly_price_major'] * 100),
            'yearly_price' => (int) round($validated['yearly_price_major'] * 100),
            'currency' => $validated['currency'],
            'student_limit' => $validated['student_limit'] ?? null,
            'user_limit' => $validated['user_limit'] ?? null,
            'features' => $validated['features'] ?? [],
            'badge' => $validated['badge'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        AuditLog::create([
            'institution_id' => null,
            'user_id' => $request->user()?->id,
            'action' => 'plan_created',
            'auditable_type' => Plan::class,
            'auditable_id' => $plan->id,
            'new_values' => ['name' => $plan->name, 'slug' => $plan->slug, 'student_limit' => $plan->student_limit],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Cache::forget('platform_dashboard_stats');

        return redirect()->route('platform.plans.index')
            ->with('success', "Plan '{$plan->name}' created successfully.");
    }

    /**
     * Show plan edit form.
     */
    public function edit(string $id): Response
    {
        $plan = Plan::findOrFail($id);

        return Inertia::render('Platform/Plans/Edit', [
            'plan' => $plan,
        ]);
    }

    /**
     * Update plan details.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $plan = Plan::findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'monthly_price_major' => ['required', 'numeric', 'min:0'],
            'yearly_price_major' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:10'],
            'student_limit' => ['nullable', 'integer', 'min:1'],
            'user_limit' => ['nullable', 'integer', 'min:1'],
            'features' => ['nullable', 'array'],
            'badge' => ['nullable', 'string', 'max:50'],
            'is_active' => ['boolean'],
            'sort_order' => ['integer'],
        ]);

        $oldValues = $plan->only(['name', 'monthly_price', 'yearly_price', 'student_limit', 'user_limit', 'is_active']);

        $plan->update([
            'name' => $validated['name'],
            'monthly_price' => (int) round($validated['monthly_price_major'] * 100),
            'yearly_price' => (int) round($validated['yearly_price_major'] * 100),
            'currency' => $validated['currency'],
            'student_limit' => $validated['student_limit'] ?? null,
            'user_limit' => $validated['user_limit'] ?? null,
            'features' => $validated['features'] ?? [],
            'badge' => $validated['badge'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        AuditLog::create([
            'institution_id' => null,
            'user_id' => $request->user()?->id,
            'action' => 'plan_updated',
            'auditable_type' => Plan::class,
            'auditable_id' => $plan->id,
            'old_values' => $oldValues,
            'new_values' => $plan->only(['name', 'monthly_price', 'yearly_price', 'student_limit', 'user_limit', 'is_active']),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Cache::forget('platform_dashboard_stats');

        return redirect()->route('platform.plans.index')
            ->with('success', "Plan '{$plan->name}' updated.");
    }

    /**
     * Delete a plan only if no institutions or subscriptions reference it.
     */
    public function destroy(Request $request, string $id): RedirectResponse
    {
        $plan = Plan::findOrFail($id);

        $inUseBySubscriptions = Subscription::where('plan_id', $plan->id)->exists();
        $inUseByInstitutions = Institution::withTrashed()->where('subscription_plan', $plan->slug)->exists();

        if ($inUseBySubscriptions || $inUseByInstitutions) {
            return redirect()->route('platform.plans.index')
                ->with('error', "Cannot delete plan '{$plan->name}' while institutions or subscriptions are assigned to it. Deactivate it instead.");
        }

        $planName = $plan->name;
        $planId = $plan->id;
        $plan->delete();

        AuditLog::create([
            'institution_id' => null,
            'user_id' => $request->user()?->id,
            'action' => 'plan_deleted',
            'auditable_type' => Plan::class,
            'auditable_id' => $planId,
            'old_values' => ['name' => $planName],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Cache::forget('platform_dashboard_stats');

        return redirect()->route('platform.plans.index')
            ->with('success', "Plan '{$planName}' deleted.");
    }
}
