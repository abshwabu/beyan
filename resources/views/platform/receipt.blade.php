@php
    $isReversed = $payment->isReversed();
    $supportEmail = \App\Domain\Platform\Models\PlatformSetting::get('support_email', 'salam@beyan.io');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\DirectionHelper::forLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ __('app.receipt.title') }} #{{ $payment->reference ?: $payment->id }} - Beyan</title>
    <style>
        body { font-family: 'Noto Sans Arabic', 'Noto Sans Ethiopic', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; margin: 40px; color: #1e293b; }
        .receipt-card { max-width: 650px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 32px; }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid {{ $isReversed ? '#e11d48' : '#e2e8f0' }}; padding-bottom: 20px; }
        .logo { font-size: 24px; font-weight: 800; color: #047857; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 9999px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-reversed { background: #ffe4e6; color: #9f1239; }
        .details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin: 24px 0; font-size: 14px; }
        .label { color: #64748b; font-size: 12px; text-transform: uppercase; font-weight: 600; margin-bottom: 4px; }
        .value { font-weight: 600; }
        .amount-box { background: {{ $isReversed ? '#fff1f2' : '#f8fafc' }}; border: 1px solid {{ $isReversed ? '#fecdd3' : '#e2e8f0' }}; border-radius: 8px; padding: 20px; text-align: center; margin: 24px 0; }
        .amount { font-size: 32px; font-weight: 900; color: {{ $isReversed ? '#9f1239' : '#0f172a' }}; }
        .note-box { margin: 16px 0; font-size: 13px; background: #fff; padding: 12px; border-inline-start: 3px solid #047857; }
        .reversal-box { margin: 16px 0; font-size: 13px; background: #fff1f2; color: #881337; padding: 12px; border-inline-start: 3px solid #e11d48; }
        .footer { text-align: center; font-size: 12px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 16px; }
        @media print {
            body { margin: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="max-width: 650px; margin: 0 auto 16px auto; text-align: end;">
        <button onclick="window.print()" style="background: #047857; color: white; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer;">
            {{ __('app.receipt.print_pdf') }}
        </button>
    </div>

    <div class="receipt-card">
        <div class="header">
            <div>
                <div class="logo">Beyan Madrasa SaaS</div>
                <div style="font-size: 12px; color: #64748b;">{{ __('app.receipt.subscription_receipt') }}</div>
            </div>
            <div>
                <span class="badge {{ $isReversed ? 'badge-reversed' : 'badge-success' }}">
                    {{ $isReversed ? __('app.receipt.reversed') : strtoupper($payment->status) }}
                </span>
            </div>
        </div>

        <div class="details-grid">
            <div>
                <div class="label">{{ __('app.receipt.reference') }}</div>
                <div class="value" dir="ltr">{{ $payment->reference ?: substr($payment->id, 0, 12) }}</div>
            </div>
            <div>
                <div class="label">{{ __('app.receipt.payment_date') }}</div>
                <div class="value" dir="ltr">{{ $payment->paid_at ? $payment->paid_at->format('Y-m-d H:i') : now()->format('Y-m-d') }}</div>
            </div>
            <div>
                <div class="label">{{ __('app.receipt.billed_institution') }}</div>
                <div class="value">{{ $institution?->name ?? __('app.receipt.deleted_institution') }}</div>
            </div>
            <div>
                <div class="label">{{ __('app.receipt.payment_method') }}</div>
                <div class="value" style="text-transform: capitalize;">{{ str_replace('_', ' ', $payment->method) }}</div>
            </div>
        </div>

        <div class="amount-box">
            <div class="label">{{ $isReversed ? __('app.receipt.amount_reversed') : __('app.receipt.total_paid') }}</div>
            <div class="amount" dir="ltr">{{ number_format($payment->amount_major, 2) }} {{ $payment->currency }}</div>
            <div style="font-size: 13px; color: #64748b; margin-top: 6px;">
                {{ $subscription?->plan?->name ?? 'Standard Plan' }} ({{ ucfirst($subscription?->billing_cycle ?? 'Monthly') }})
            </div>
        </div>

        @if($isReversed && $payment->reversal_reason)
            <div class="reversal-box">
                <strong>{{ __('app.receipt.reversal_reason') }}:</strong> {{ $payment->reversal_reason }}
            </div>
        @endif

        <div class="details-grid">
            <div>
                <div class="label">{{ __('app.receipt.recorded_by') }}</div>
                <div class="value">{{ $payment->recorded_by }}</div>
            </div>
            <div>
                <div class="label">{{ __('app.receipt.subscription_end') }}</div>
                <div class="value" dir="ltr">{{ $subscription?->ends_at ? $subscription->ends_at->format('Y-m-d') : '—' }}</div>
            </div>
        </div>

        @if($payment->note)
            <div class="note-box">
                <strong>{{ __('app.receipt.note') }}:</strong> {{ $payment->note }}
            </div>
        @endif

        <div class="footer">
            {{ __('app.receipt.official_platform_footer') }} · <span dir="ltr">{{ $supportEmail }}</span>
        </div>
    </div>
</body>
</html>
