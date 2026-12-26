<?php

namespace App\Domain\Platform\Mail;

use App\Domain\Institution\Models\Institution;
use App\Domain\Platform\Models\PlatformSetting;
use App\Domain\Platform\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionExpiryReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Institution $institution,
        public Subscription $subscription,
        public string $reminderWindow
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Beyan Subscription Reminder ({$this->reminderWindow}): {$this->institution->name}",
        );
    }

    public function content(): Content
    {
        $name = e($this->institution->name);
        $plan = e($this->subscription->plan?->name ?? ucfirst((string) $this->institution->subscription_plan));
        $endsAt = e(($this->subscription->ends_at ?? $this->subscription->trial_ends_at)?->toFormattedDateString() ?? '');
        $supportEmail = e((string) PlatformSetting::get('support_email', 'salam@beyan.io'));
        $supportPhone = e((string) PlatformSetting::get('support_phone', '+251 91 123 4567'));
        $billingUrl = e(route('billing.index'));

        return new Content(
            htmlString: "
                <div style=\"font-family: sans-serif; line-height: 1.6; color: #1e293b; max-width: 560px; margin: 0 auto;\">
                    <h2 style=\"color: #0f172a;\">Subscription Renewal Reminder</h2>
                    <p>Assalamu Alaikum,</p>
                    <p>Your <strong>{$plan}</strong> subscription for <strong>{$name}</strong> is scheduled to end on <strong>{$endsAt}</strong>.</p>
                    <p>Please renew before expiry to avoid interruption to your teachers, students, and daily attendance tracking.</p>
                    <p style=\"margin: 24px 0;\">
                        <a href=\"{$billingUrl}\" style=\"background: #059669; color: #ffffff; padding: 12px 24px; border-radius: 8px; text-decoration: none; display: inline-block; font-weight: 600;\">View Subscription &amp; Billing</a>
                    </p>
                    <p style=\"font-size: 13px; color: #475569;\">Need help? Contact Beyan Support at {$supportEmail} or {$supportPhone}.</p>
                </div>
            "
        );
    }
}
