<?php

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Finance\Models\Plan;
use App\Domain\Institution\Audit\Models\AuditLog;
use App\Domain\Institution\Models\DemoRequest;
use App\Domain\Institution\Models\Institution;
use App\Domain\Platform\Models\PlatformPayment;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Students\Models\Student;
use App\Domain\Teachers\Models\Teacher;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class PlatformOverviewController extends Controller
{
    /**
     * Display the Platform Super Admin Overview Dashboard.
     */
    public function index(Request $request): Response|JsonResponse
    {
        // 1. Cached heavy aggregate statistics (cached for 60 seconds, invalidated on mutations)
        $stats = Cache::remember('platform_dashboard_stats', 60, function () {
            $now = Carbon::now();

            // Active non-deleted institution IDs
            $activeInstSubquery = Institution::select('id');

            $trialCount = Institution::where('status', 'active')
                ->where('subscription_plan', 'trial')
                ->count();

            $activePaidCount = Institution::where('status', 'active')
                ->where(function ($q) {
                    $q->whereNull('subscription_plan')
                        ->orWhere('subscription_plan', '!=', 'trial');
                })
                ->count();

            $statuses = [
                'trial' => $trialCount,
                'active' => $activePaidCount,
                'suspended' => Institution::where('status', 'suspended')->count(),
                'inactive' => Institution::where('status', 'inactive')->count(),
                'expired' => Subscription::whereHas('institution')->where('status', 'expired')->count(),
            ];

            // New institutions this month
            $newThisMonth = Institution::where('created_at', '>=', $now->copy()->startOfMonth())->count();

            // Global platform aggregate counts (excluding soft-deleted institutions)
            $totalStudents = Student::withoutInstitutionScope()
                ->whereIn('institution_id', $activeInstSubquery)
                ->count();
            $totalTeachers = Teacher::withoutInstitutionScope()
                ->whereIn('institution_id', $activeInstSubquery)
                ->count();

            // Monthly Recurring Revenue (MRR) estimate: yearly subscribers amortized by / 12
            $plans = Plan::all()->keyBy('id');
            $plansBySlug = $plans->keyBy('slug');

            $activeSubs = Subscription::whereHas('institution', fn ($q) => $q->where('status', 'active'))
                ->where('status', 'active')
                ->get(['institution_id', 'plan_id', 'billing_cycle']);

            $mrr = 0.0;
            $countedInstitutions = [];

            foreach ($activeSubs as $sub) {
                if (isset($countedInstitutions[$sub->institution_id])) {
                    continue;
                }
                $plan = $sub->plan_id ? ($plans[$sub->plan_id] ?? null) : null;
                if ($plan) {
                    $monthlyContribution = $sub->billing_cycle === 'yearly'
                        ? ($plan->yearly_price_major / 12)
                        : $plan->monthly_price_major;
                    $mrr += $monthlyContribution;
                    $countedInstitutions[$sub->institution_id] = true;
                }
            }

            // Fallback for legacy active institutions without a Subscription row
            $legacyInstitutions = Institution::where('status', 'active')
                ->whereNotNull('subscription_plan')
                ->where('subscription_plan', '!=', 'trial')
                ->whereNotIn('id', array_keys($countedInstitutions))
                ->get(['subscription_plan']);

            foreach ($legacyInstitutions as $inst) {
                if (isset($plansBySlug[$inst->subscription_plan])) {
                    $mrr += $plansBySlug[$inst->subscription_plan]->monthly_price_major;
                }
            }

            // Trials ending in the next 7 days
            $trialsEndingSoon = Institution::where('subscription_plan', 'trial')
                ->whereBetween('subscription_ends_at', [$now, $now->copy()->addDays(7)])
                ->count();

            // Overdue subscriptions (non-deleted institutions only)
            $overdueSubscriptions = Subscription::whereHas('institution')
                ->whereIn('status', ['grace_period', 'expired'])
                ->count();

            return [
                'total_institutions' => Institution::count(),
                'statuses' => $statuses,
                'new_this_month' => $newThisMonth,
                'total_students' => $totalStudents,
                'total_teachers' => $totalTeachers,
                'mrr_etb' => round($mrr, 2),
                'trials_ending_soon' => $trialsEndingSoon,
                'overdue_subscriptions' => $overdueSubscriptions,
            ];
        });

        // 2. Real-time recent items (lightweight queries)
        $recentDemoRequests = DemoRequest::latest()->take(5)->get();
        $recentAuditEvents = AuditLog::with('user')->latest()->take(8)->get();
        $recentPayments = PlatformPayment::with('institution')->latest()->take(5)->get();

        if ($request->wantsJson()) {
            return response()->json([
                'stats' => $stats,
                'recent_demo_requests' => $recentDemoRequests,
                'recent_audit_events' => $recentAuditEvents,
                'recent_payments' => $recentPayments,
            ]);
        }

        return Inertia::render('Platform/Overview', [
            'stats' => $stats,
            'recentDemoRequests' => $recentDemoRequests,
            'recentAuditEvents' => $recentAuditEvents,
            'recentPayments' => $recentPayments,
        ]);
    }
}
