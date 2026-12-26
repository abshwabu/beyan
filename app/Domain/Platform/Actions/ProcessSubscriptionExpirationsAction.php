<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Institution\Models\Institution;
use App\Domain\Platform\Mail\SubscriptionExpiryReminderMail;
use App\Domain\Platform\Models\PlatformSetting;
use App\Domain\Platform\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class ProcessSubscriptionExpirationsAction
{
    /**
     * Process subscription expirations, grace periods, and expiration reminders.
     * Evaluates only the latest subscription for each non-soft-deleted institution.
     *
     * @return array{expired: int, grace_period: int, reminders_sent: int}
     */
    public function execute(): array
    {
        $now = Carbon::now();
        $expiredCount = 0;
        $graceCount = 0;
        $remindersCount = 0;

        $defaultGraceDays = Schema::hasTable('platform_settings')
            ? (int) PlatformSetting::get('default_grace_days', 7)
            : 7;

        // Evaluate only non-deleted institutions' latest subscription so superseded rows never suspend active tenants
        $institutions = Institution::with(['latestSubscription.plan', 'users' => fn ($q) => $q->whereIn('role', ['owner', 'Owner'])])
            ->get();

        foreach ($institutions as $institution) {
            /** @var Subscription|null $subscription */
            $subscription = $institution->latestSubscription;

            if (! $subscription || ! in_array($subscription->status, ['trial', 'active', 'grace_period'], true)) {
                continue;
            }

            $endsAt = $subscription->ends_at ?? $subscription->trial_ends_at;
            if (! $endsAt) {
                continue;
            }

            $graceDays = $subscription->grace_days ?? $defaultGraceDays;
            $expirationThreshold = $endsAt->copy()->addDays($graceDays);

            // Scenario A: Subscription is beyond grace period -> Expire & Suspend Institution
            if ($now->greaterThanOrEqualTo($expirationThreshold)) {
                DB::transaction(function () use ($subscription, $institution) {
                    $oldSubStatus = $subscription->status;
                    $subscription->update(['status' => 'expired']);

                    if ($institution->status !== 'suspended') {
                        $oldInstStatus = $institution->status;
                        $institution->update(['status' => 'suspended']);
                        $institution->recordAudit('subscription_expired_suspended', ['status' => $oldInstStatus], ['status' => 'suspended']);
                    }

                    $subscription->recordAudit('status_changed', ['status' => $oldSubStatus], ['status' => 'expired']);
                });

                $expiredCount++;

                continue;
            }

            // Scenario B: Subscription is past ends_at but still within grace period -> Grace Period
            if ($now->greaterThanOrEqualTo($endsAt) && $subscription->status !== 'grace_period') {
                DB::transaction(function () use ($subscription) {
                    $oldStatus = $subscription->status;
                    $subscription->update(['status' => 'grace_period']);
                    $subscription->recordAudit('entered_grace_period', ['status' => $oldStatus], ['status' => 'grace_period']);
                });

                $graceCount++;
            }

            // Scenario C: Expiry Reminders (7, 3, and 1 days before expiry in institution timezone)
            if ($now->lessThan($endsAt)) {
                $tz = $institution->timezone ?: 'UTC';
                $daysRemaining = (int) $now->copy()->setTimezone($tz)->startOfDay()
                    ->diffInDays($endsAt->copy()->setTimezone($tz)->startOfDay(), false);

                $history = $subscription->reminder_history ?? [];

                $reminderKey = match (true) {
                    $daysRemaining <= 1 => '1d',
                    $daysRemaining <= 3 => '3d',
                    $daysRemaining <= 7 => '7d',
                    default => null,
                };

                if ($reminderKey && empty($history[$reminderKey])) {
                    $history[$reminderKey] = $now->toIso8601String();
                    $subscription->update(['reminder_history' => $history]);

                    $recipient = $institution->users->first()?->email
                        ?? (is_array($institution->contact) ? ($institution->contact['email'] ?? null) : null);

                    if ($recipient) {
                        try {
                            Mail::to($recipient)->send(new SubscriptionExpiryReminderMail($institution, $subscription, $reminderKey));
                        } catch (\Throwable $e) {
                            Log::warning("Failed sending {$reminderKey} reminder to {$recipient}: {$e->getMessage()}");
                        }
                    }

                    Log::info("Dispatched {$reminderKey} subscription expiry reminder for institution: {$institution->name}");
                    $remindersCount++;
                }
            }
        }

        return [
            'expired' => $expiredCount,
            'grace_period' => $graceCount,
            'reminders_sent' => $remindersCount,
        ];
    }
}
