<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\FeeInvoice;
use App\Domain\Finance\Models\Payment;
use App\Domain\Finance\Services\FinanceNumberGenerator;
use App\Domain\Institution\Models\Institution;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPaymentReversalAction
{
    public function __construct(
        protected FinanceNumberGenerator $numberGenerator
    ) {}

    /**
     * Issue an append-only payment reversal or refund, adjusting invoice balance atomically.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data): Payment
    {
        $originalPaymentId = $data['original_payment_id'];
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));

        if (empty($idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['An idempotency key is required for reversal.'],
            ]);
        }

        /** @var Payment $originalPayment */
        $originalPayment = Payment::query()->findOrFail($originalPaymentId);

        if ($originalPayment->isReversal()) {
            throw ValidationException::withMessages([
                'original_payment_id' => ['Cannot reverse or refund an existing reversal/refund record.'],
            ]);
        }

        /** @var Institution $institution */
        $institution = $originalPayment->institution ?? Institution::findOrFail($originalPayment->institution_id);

        return DB::transaction(function () use (
            $institution,
            $originalPayment,
            $idempotencyKey,
            $data
        ) {
            // Lock invoice and original payment before checking idempotency & refundable cap
            $invoice = FeeInvoice::query()->lockForUpdate()->findOrFail($originalPayment->fee_invoice_id);
            $lockedOriginal = Payment::query()->lockForUpdate()->findOrFail($originalPayment->id);

            // Idempotency check inside the transaction
            $existing = Payment::query()
                ->where('institution_id', $lockedOriginal->institution_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing->load(['invoice.student', 'recorder', 'originalPayment']);
            }

            // Calculate maximum refundable amount inside the lock to eliminate over-refund races
            $alreadyRefunded = (int) $lockedOriginal->reversals()->sum('amount');
            $maxRefundable = $lockedOriginal->amount - $alreadyRefunded;

            $refundAmount = isset($data['amount_minor_units'])
                ? (int) $data['amount_minor_units']
                : (isset($data['amount']) ? (int) round(((float) $data['amount']) * 100) : $maxRefundable);

            if ($refundAmount <= 0 || $refundAmount > $maxRefundable) {
                throw ValidationException::withMessages([
                    'amount' => ["Refund amount must be between 1 and {$maxRefundable} minor units."],
                ]);
            }

            $paymentNumber = $this->numberGenerator->nextPaymentNumber($institution);

            /** @var Payment $reversal */
            $reversal = Payment::create([
                'institution_id' => $institution->id,
                'fee_invoice_id' => $invoice->id,
                'payment_number' => $paymentNumber,
                'amount' => $refundAmount,
                'payment_method' => $lockedOriginal->payment_method,
                'reference_number' => $data['reference_number'] ?? "REV-{$lockedOriginal->payment_number}",
                'date' => $data['date'] ?? now()->toDateString(),
                'recorded_by' => $data['recorded_by'],
                'idempotency_key' => $idempotencyKey,
                'type' => $data['type'] ?? 'reversal', // refund|reversal
                'reversal_payment_id' => $lockedOriginal->id,
                'notes' => $data['notes'] ?? $data['reason'] ?? 'Payment correction/reversal',
            ]);

            // Recompute balance inside the same transaction
            $invoice->recalculateBalance();

            return $reversal->load(['invoice.student', 'recorder', 'originalPayment']);
        });
    }
}
