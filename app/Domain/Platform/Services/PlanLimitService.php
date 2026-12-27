<?php

namespace App\Domain\Platform\Services;

use App\Domain\Auth\Models\User;
use App\Domain\Finance\Models\Plan;
use App\Domain\Institution\Models\Institution;
use App\Domain\Platform\Models\PlatformSetting;
use App\Domain\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PlanLimitService
{
    /**
     * Resolve the active Plan model for an institution (if any).
     */
    public function resolvePlan(Institution $institution): ?Plan
    {
        $subscription = $institution->latestSubscription;

        if ($subscription && $subscription->plan) {
            return $subscription->plan;
        }

        if ($institution->subscription_plan) {
            return Plan::where('slug', $institution->subscription_plan)->first();
        }

        return null;
    }

    /**
     * Determine whether an institution's subscription period has ended (placing the workspace in read-only mode).
     */
    public function isSubscriptionEnded(Institution $institution): bool
    {
        $subscription = $institution->latestSubscription()->first();

        if ($subscription) {
            if (in_array($subscription->status, ['expired', 'cancelled'], true)) {
                return true;
            }

            $endsAt = $subscription->ends_at ?? $subscription->trial_ends_at;

            if ($endsAt && Carbon::now()->greaterThan($endsAt)) {
                return true;
            }

            return false;
        }

        $institutionEndsAt = $institution->fresh()?->subscription_ends_at ?? $institution->subscription_ends_at;

        if ($institutionEndsAt && Carbon::now()->greaterThan($institutionEndsAt)) {
            return true;
        }

        return false;
    }

    /**
     * Check if an institution can add more students under its current plan.
     */
    public function canAddStudent(Institution $institution): bool
    {
        if ($this->isSubscriptionEnded($institution)) {
            return false;
        }

        $limit = $this->getStudentLimit($institution);

        if ($limit === null) {
            return true;
        }

        $currentCount = $this->getCurrentStudentCount($institution);

        return $currentCount < $limit;
    }

    /**
     * Assert that the institution can add a student or throw a friendly validation exception.
     *
     * @throws ValidationException
     */
    public function ensureCanAddStudent(Institution $institution): void
    {
        if ($this->isSubscriptionEnded($institution)) {
            throw ValidationException::withMessages([
                'plan_limit' => 'Your subscription has ended. Your workspace is currently in read-only mode. Please renew your plan to register or reactivate students.',
            ]);
        }

        if (! $this->canAddStudent($institution)) {
            $limit = $this->getStudentLimit($institution);
            $planName = $this->getPlanName($institution);

            throw ValidationException::withMessages([
                'plan_limit' => "Your institution has reached the maximum student limit ({$limit}) for the {$planName} plan. Please upgrade your subscription to register more students.",
            ]);
        }
    }

    /**
     * Check if an institution can add more staff/users under its current plan.
     */
    public function canAddUser(Institution $institution): bool
    {
        if ($this->isSubscriptionEnded($institution)) {
            return false;
        }

        $limit = $this->getUserLimit($institution);

        if ($limit === null) {
            return true;
        }

        return $this->getCurrentUserCount($institution) < $limit;
    }

    /**
     * Assert that the institution can add another staff user or throw a validation exception.
     *
     * @throws ValidationException
     */
    public function ensureCanAddUser(Institution $institution): void
    {
        if ($this->isSubscriptionEnded($institution)) {
            throw ValidationException::withMessages([
                'plan_limit' => 'Your subscription has ended. Your workspace is currently in read-only mode. Please renew your plan to add staff members.',
            ]);
        }

        if (! $this->canAddUser($institution)) {
            $limit = $this->getUserLimit($institution);
            $planName = $this->getPlanName($institution);

            throw ValidationException::withMessages([
                'plan_limit' => "Your institution has reached the maximum staff/user limit ({$limit}) for the {$planName} plan. Please upgrade your subscription to add more users.",
            ]);
        }
    }

    /**
     * Get the student limit for an institution.
     */
    public function getStudentLimit(Institution $institution): ?int
    {
        $plan = $this->resolvePlan($institution);
        if ($plan) {
            return $plan->student_limit;
        }

        if ($institution->subscription_plan === 'trial') {
            return 50;
        }

        return null;
    }

    /**
     * Get the user/staff limit for an institution.
     */
    public function getUserLimit(Institution $institution): ?int
    {
        $plan = $this->resolvePlan($institution);
        if ($plan) {
            return $plan->user_limit;
        }

        return null;
    }

    /**
     * Get the current count of active students.
     */
    public function getCurrentStudentCount(Institution $institution): int
    {
        return Student::withoutInstitutionScope()
            ->where('institution_id', $institution->id)
            ->whereIn('status', ['active', 'suspended'])
            ->count();
    }

    /**
     * Get the current count of users belonging to the institution.
     */
    public function getCurrentUserCount(Institution $institution): int
    {
        return User::withoutInstitutionScope()
            ->where('institution_id', $institution->id)
            ->count();
    }

    /**
     * Get human-readable plan name.
     */
    public function getPlanName(Institution $institution): string
    {
        $plan = $this->resolvePlan($institution);
        if ($plan) {
            return $plan->name;
        }

        if ($institution->subscription_plan) {
            return ucfirst($institution->subscription_plan);
        }

        return 'Starter';
    }

    /**
     * Get complete usage and subscription status summary for an institution.
     *
     * @return array<string, mixed>
     */
    public function getUsageSummary(Institution $institution): array
    {
        $studentLimit = $this->getStudentLimit($institution);
        $studentCount = $this->getCurrentStudentCount($institution);
        $userLimit = $this->getUserLimit($institution);
        $userCount = $this->getCurrentUserCount($institution);

        $subscription = $institution->latestSubscription;
        $endsAt = $subscription?->ends_at ?? $subscription?->trial_ends_at ?? $institution->subscription_ends_at;
        $daysRemaining = $endsAt ? (int) Carbon::now()->startOfDay()->diffInDays($endsAt->copy()->startOfDay(), false) : null;
        $isEnded = $this->isSubscriptionEnded($institution);
        $status = $subscription?->status ?? ($institution->subscription_plan === 'trial' ? 'trial' : 'active');
        if ($isEnded && ! in_array($status, ['expired', 'grace_period', 'cancelled'], true)) {
            $status = 'expired';
        }

        $support = Schema::hasTable('platform_settings')
            ? [
                'phone' => PlatformSetting::get('support_phone', '+251 91 123 4567'),
                'email' => PlatformSetting::get('support_email', 'salam@beyan.io'),
                'telegram' => PlatformSetting::get('support_telegram', '@beyan_academy'),
            ]
            : [
                'phone' => '+251 91 123 4567',
                'email' => 'salam@beyan.io',
                'telegram' => '@beyan_academy',
            ];

        return [
            'plan_name' => $this->getPlanName($institution),
            'plan_slug' => $institution->subscription_plan ?? 'trial',
            'subscription_status' => $status,
            'billing_cycle' => $subscription?->billing_cycle ?? 'monthly',
            'ends_at' => $endsAt?->toDateString(),
            'trial_ends_at' => $subscription?->trial_ends_at?->toDateString(),
            'grace_days' => $subscription?->grace_days ?? 7,
            'days_remaining' => $daysRemaining,
            'is_trial' => $status === 'trial' || $institution->subscription_plan === 'trial',
            'is_in_grace_period' => $status === 'grace_period',
            'is_expired' => $isEnded,
            'is_read_only' => $isEnded,
            'support' => $support,
            'student_count' => $studentCount,
            'student_limit' => $studentLimit,
            'is_unlimited' => $studentLimit === null,
            'is_limit_reached' => $studentLimit !== null && $studentCount >= $studentLimit,
            'usage_percentage' => $studentLimit ? min(100, (int) round(($studentCount / $studentLimit) * 100)) : 0,
            'user_count' => $userCount,
            'user_limit' => $userLimit,
            'is_user_unlimited' => $userLimit === null,
            'is_user_limit_reached' => $userLimit !== null && $userCount >= $userLimit,
            'user_usage_percentage' => $userLimit ? min(100, (int) round(($userCount / $userLimit) * 100)) : 0,
        ];
    }
}
