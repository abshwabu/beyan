<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Finance\Models\Plan;
use App\Domain\Institution\Models\Institution;
use App\Domain\Platform\Models\PlatformPayment;
use App\Domain\Platform\Models\PlatformSetting;
use App\Domain\Platform\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RecordPlatformPaymentAction
{
    /**
     * Record a manual subscription payment for an institution.
     * Enforces strict transactional idempotency, plan sync, and subscription extension.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, string $recordedBy): PlatformPayment
    {
        $idempotencyKey = trim((string) $data['idempotency_key']);

        /** @var Institution $institution */
        $institution = Institution::findOrFail($data['institution_id']);

        $defaultGraceDays = Schema::hasTable('platform_settings')
            ? (int) PlatformSetting::get('default_grace_days', 7)
            : 7;

        $payment = DB::transaction(function () use ($data, $recordedBy, $institution, $idempotencyKey, $defaultGraceDays) {
            // 1. Transactional Idempotency Check
            $existing = PlatformPayment::where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                if ($existing->institution_id !== $institution->id) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['This idempotency key was already used for a different institution.'],
                    ]);
                }

                Log::info("Idempotent payment request detected for key: {$idempotencyKey}. Returning existing record.");

                return $existing;
            }

            // 2. Resolve optional target plan (allows upgrading a trial institution on first payment)
            $targetPlan = null;
            if (! empty($data['plan_id'])) {
                $targetPlan = Plan::find($data['plan_id']);
            } elseif (! empty($data['plan_slug'])) {
                $targetPlan = Plan::where('slug', $data['plan_slug'])->first();
            }

            // 3. Find or create subscription (strictly scoped to $institution)
            /** @var Subscription|null $subscription */
            $subscription = null;

            if (! empty($data['subscription_id'])) {
                $subscription = Subscription::where('institution_id', $institution->id)
                    ->find($data['subscription_id']);
            }

            if (! $subscription) {
                $subscription = $institution->latestSubscription;
            }

            if (! $subscription) {
                $plan = $targetPlan ?? Plan::where('slug', $institution->subscription_plan)->first();

                $subscription = Subscription::create([
                    'institution_id' => $institution->id,
                    'plan_id' => $plan?->id,
                    'billing_cycle' => $data['billing_cycle'] ?? 'monthly',
                    'status' => 'active',
                    'starts_at' => Carbon::now(),
                    'ends_at' => Carbon::now(),
                    'grace_days' => $defaultGraceDays,
                ]);
            }

            // 4. Create append-only payment record
            $payment = PlatformPayment::create([
                'institution_id' => $institution->id,
                'subscription_id' => $subscription->id,
                'amount' => (int) $data['amount'],
                'currency' => $data['currency'] ?? 'ETB',
                'method' => $data['method'] ?? 'bank_transfer',
                'reference' => $data['reference'] ?? null,
                'paid_at' => ! empty($data['paid_at']) ? Carbon::parse($data['paid_at']) : Carbon::now(),
                'recorded_by' => $recordedBy,
                'note' => $data['note'] ?? null,
                'proof_path' => $data['proof_path'] ?? null,
                'status' => 'completed',
                'idempotency_key' => $idempotencyKey,
            ]);

            // 5. Calculate extension period
            $billingCycle = $data['billing_cycle'] ?? $subscription->billing_cycle ?? 'monthly';
            $daysToAdd = ($billingCycle === 'yearly') ? 365 : 30;

            $previousEndsAt = $subscription->ends_at;
            $baseDate = ($previousEndsAt && $previousEndsAt->isFuture())
                ? $previousEndsAt
                : Carbon::now();

            $newEndsAt = $baseDate->copy()->addDays($daysToAdd);

            // Resolve plan upgrade when paying for a trial or switching plans
            $resolvedPlan = $targetPlan ?? $subscription->plan;
            if (! $resolvedPlan && $institution->subscription_plan === 'trial') {
                $resolvedPlan = Plan::where('is_active', true)->orderBy('sort_order')->first();
            }

            // Update subscription & reset reminder history for the new cycle
            $subscription->update([
                'plan_id' => $resolvedPlan?->id ?? $subscription->plan_id,
                'status' => 'active',
                'ends_at' => $newEndsAt,
                'billing_cycle' => $billingCycle,
                'reminder_history' => [],
            ]);

            // Sync with institution record
            $oldStatus = $institution->status;
            $institutionUpdate = [
                'subscription_ends_at' => $newEndsAt,
                'status' => ($institution->status === 'suspended') ? 'active' : $institution->status,
            ];

            if ($resolvedPlan) {
                $institutionUpdate['subscription_plan'] = $resolvedPlan->slug;
            }

            $institution->update($institutionUpdate);

            // Audit logging inside transaction (storing days_added for exact reversal rollback)
            $payment->recordAudit('payment_recorded', null, [
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'method' => $payment->method,
                'reference' => $payment->reference,
                'billing_cycle' => $billingCycle,
                'days_added' => $daysToAdd,
                'previous_ends_at' => $previousEndsAt?->toIso8601String(),
                'new_ends_at' => $newEndsAt->toIso8601String(),
            ]);

            if ($oldStatus === 'suspended') {
                $institution->recordAudit('reactivated_via_payment', ['status' => 'suspended'], ['status' => 'active']);
            }

            return $payment;
        });

        Cache::forget('platform_dashboard_stats');

        return $payment;
    }
}
