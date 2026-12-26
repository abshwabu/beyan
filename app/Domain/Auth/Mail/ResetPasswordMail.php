<?php

namespace App\Domain\Auth\Mail;

use App\Domain\Auth\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ResetPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $token
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Reset your Beyan password'),
        );
    }

    public function content(): Content
    {
        $resetUrl = route('password.reset', [
            'token' => $this->token,
            'email' => $this->user->email,
        ]);

        $name = e($this->user->name);
        $safeUrl = e($resetUrl);
        $title = e(__('Password Reset Request'));
        $greeting = e(__('Assalamu Alaikum :name,', ['name' => $this->user->name]));
        $body = e(__('We received a request to reset the password for your Beyan account. Click the button below to choose a new password:'));
        $cta = e(__('Reset Password'));
        $fallback = e(__('If the button does not work, copy and paste this link into your browser:'));
        $expiry = e(__('This password reset link will expire in 60 minutes. If you did not request a password reset, no action is required.'));

        return new Content(
            htmlString: "
                <div style=\"font-family: sans-serif; line-height: 1.6; color: #1e293b; max-width: 560px; margin: 0 auto;\">
                    <h2 style=\"color: #0f172a;\">{$title}</h2>
                    <p>{$greeting}</p>
                    <p>{$body}</p>
                    <p style=\"margin: 24px 0;\">
                        <a href=\"{$safeUrl}\" style=\"background: #059669; color: #ffffff; padding: 12px 24px; border-radius: 8px; text-decoration: none; display: inline-block; font-weight: 600;\">{$cta}</a>
                    </p>
                    <p style=\"font-size: 13px; color: #475569;\">{$fallback}<br><a href=\"{$safeUrl}\">{$safeUrl}</a></p>
                    <p style=\"font-size: 12px; color: #64748b; margin-top: 24px;\">{$expiry}</p>
                </div>
            "
        );
    }
}
