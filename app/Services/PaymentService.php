<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function record(Reservation $reservation, array $data, User $user): Payment
    {
        return DB::transaction(function () use ($reservation, $data, $user): Payment {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->status === 'annulee') {
                throw ValidationException::withMessages([
                    'reservation_id' => 'Un paiement ne peut pas être imputé à une réservation annulée.',
                ]);
            }
            $rate = $data['currency'] === 'EUR'
                ? (float) DB::table('hotel_settings')->where('key', 'eur_exchange_rate')->value('value')
                : 1.0;
            if ($rate <= 0) {
                throw ValidationException::withMessages(['currency' => 'Le taux de change configuré est invalide.']);
            }

            $amountXof = round((float) $data['amount'] * $rate, 2);
            $paidXof = (float) $reservation->payments()->sum('amount_xof');
            $remaining = max(0, (float) $reservation->total_amount - $paidXof);
            if ($amountXof > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'Le paiement dépasse le solde restant de '.number_format($remaining, 0, ',', ' ')." XOF.",
                ]);
            }

            $payment = $reservation->payments()->create([
                'recorded_by' => $user->id,
                'amount' => $data['amount'],
                'currency' => $data['currency'],
                'exchange_rate' => $rate,
                'amount_xof' => $amountXof,
                'method' => $data['method'],
                'is_deposit' => $data['is_deposit'] ?? false,
                'paid_at' => $data['paid_at'],
                'reference' => $data['reference'] ?? null,
            ]);

            $this->audit->record('payment.recorded', 'payment', $payment->id, [
                'reservation_id' => $reservation->id,
                'amount_xof' => $amountXof,
            ]);

            return $payment;
        });
    }
}
