<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Institution\Audit\Models\AuditLog;
use App\Domain\Platform\Models\PlatformPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReversePlatformPaymentAction
{
    /**
     * Reverse an existing subscription payment with audited reason and roll back its subscription extension.
     */
    public function execute(string $paymentId, string $reason, string $reversedBy): PlatformPayment
    {
        $payment = PlatformPayment::with(['subscription', 'institution'])->findOrFail($paymentId);

        if ($payment->isReversed()) {
            throw new InvalidArgumentException('This payment has already been reversed.');
        }

        $result = DB::transaction(function () use ($payment, $reason, $reversedBy) {
            $payment->update([
                'status' => 'reversed',
                'reversal_reason' => $reason,
                'reversed_at' => Carbon::now(),
                'reversed_by' => $reversedBy,
            ]);

            // Roll back subscription extension granted by this payment
            $subscription = $payment->subscription;
            $institution = $payment->institution;

            if ($subscription && $subscription->ends_at) {
                $recordedAudit = AuditLog::where('auditable_type', PlatformPayment::class)
                    ->where('auditable_id', $payment->id)
                    ->where('action', 'payment_recorded')
                    ->latest()
                    ->first();

                $daysToSubtract = (int) ($recordedAudit?->new_values['days_added']
                    ?? ($subscription->billing_cycle === 'yearly' ? 365 : 30));

                $rolledBackEndsAt = $subscription->ends_at->copy()->subDays($daysToSubtract);
                $now = Carbon::now();
                $graceDays = $subscription->grace_days ?? 7;

                $newStatus = match (true) {
                    $now->greaterThanOrEqualTo($rolledBackEndsAt->copy()->addDays($graceDays)) => 'expired',
                    $now->greaterThanOrEqualTo($rolledBackEndsAt) => 'grace_period',
                    default => $subscription->status,
                };

                $subscription->update([
                    'ends_at' => $rolledBackEndsAt,
                    'status' => $newStatus,
                ]);

                if ($institution) {
                    $institution->update([
                        'subscription_ends_at' => $rolledBackEndsAt,
                    ]);
                }
            }

            $payment->recordAudit('payment_reversed', ['status' => 'completed'], [
                'status' => 'reversed',
                'reason' => $reason,
                'reversed_by' => $reversedBy,
                'rolled_back_ends_at' => $subscription?->fresh()?->ends_at?->toIso8601String(),
            ]);

            return $payment;
        });

        Cache::forget('platform_dashboard_stats');

        return $result;
    }
}
