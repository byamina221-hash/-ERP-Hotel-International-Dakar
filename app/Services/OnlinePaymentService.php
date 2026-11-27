<?php

namespace App\Services;

use App\Exceptions\PaymentProviderException;
use App\Models\OnlinePaymentLink;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

class OnlinePaymentService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function createWaveLink(Reservation $reservation, User $creator): OnlinePaymentLink
    {
        $apiKey = config('services.wave.api_key');
        if (! is_string($apiKey) || $apiKey === '') {
            throw ValidationException::withMessages([
                'provider' => 'Le paiement Wave n’est pas encore configuré. Ajoutez WAVE_API_KEY dans le fichier .env.',
            ]);
        }

        if (! Str::startsWith((string) config('app.url'), 'https://')) {
            throw ValidationException::withMessages([
                'provider' => 'Le paiement Wave exige une URL publique HTTPS. Configurez APP_URL avec le domaine HTTPS du site.',
            ]);
        }

        [$link, $created, $activeLink] = DB::transaction(function () use ($reservation, $creator): array {
            $lockedReservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($lockedReservation->status === 'annulee') {
                throw ValidationException::withMessages([
                    'provider' => 'Un lien de paiement ne peut pas être créé pour une réservation annulée.',
                ]);
            }

            $paid = (float) $lockedReservation->payments()->sum('amount_xof');
            $balance = round((float) $lockedReservation->total_amount - $paid, 2);
            if ($balance <= 0.01) {
                throw ValidationException::withMessages([
                    'provider' => 'Cette réservation ne présente aucun solde à payer.',
                ]);
            }
            if (abs($balance - round($balance)) > 0.001) {
                throw ValidationException::withMessages([
                    'provider' => 'Wave accepte uniquement des montants entiers en XOF. Vérifiez le solde de la réservation.',
                ]);
            }

            $activeLink = $lockedReservation->onlinePaymentLinks()
                ->where('provider', 'wave')
                ->where(function ($query): void {
                    $query->where('status', 'creating')
                        ->orWhere(function ($query): void {
                            $query->where('status', 'pending')
                                ->where('expires_at', '>', now());
                        });
                })
                ->latest('id')
                ->first();

            if ($activeLink) {
                if ($activeLink->status === 'creating') {
                    throw ValidationException::withMessages([
                        'provider' => 'Un lien Wave est déjà en cours de création. Réessayez dans quelques instants.',
                    ]);
                }

                if (abs((float) $activeLink->amount_xof - $balance) < 0.001) {
                    return [$activeLink, false, null];
                }

                return [null, false, $activeLink];
            }

            $link = OnlinePaymentLink::query()->create([
                'reservation_id' => $lockedReservation->id,
                'created_by' => $creator->id,
                'provider' => 'wave',
                'order_id' => Str::random(40),
                'amount_xof' => $balance,
                'currency' => 'XOF',
                'status' => 'creating',
            ]);

            return [$link, true, null];
        });

        if ($activeLink) {
            $this->expireActiveLink($activeLink);

            return $this->createWaveLink($reservation->fresh(), $creator);
        }

        if (! $created) {
            return $link;
        }

        $resultUrl = rtrim((string) config('app.url'), '/')
            .route('online-payments.result', ['orderId' => $link->order_id], false);
        $payload = [
            'amount' => number_format((float) $link->amount_xof, 0, '.', ''),
            'currency' => 'XOF',
            'client_reference' => $link->order_id,
            'success_url' => $resultUrl.'?result=success',
            'error_url' => $resultUrl.'?result=error',
        ];

        try {
            $response = Http::acceptJson()
                ->withToken($apiKey)
                ->timeout(15)
                ->post(rtrim((string) config('services.wave.base_url'), '/').'/v1/checkout/sessions', $payload)
                ->throw();
            $session = $response->json();

            if (! is_array($session)
                || ! is_string($session['id'] ?? null)
                || ! is_string($session['wave_launch_url'] ?? null)
                || ! filter_var($session['wave_launch_url'], FILTER_VALIDATE_URL)
                || strtolower((string) parse_url($session['wave_launch_url'], PHP_URL_SCHEME)) !== 'https'
                || strtolower((string) parse_url($session['wave_launch_url'], PHP_URL_HOST)) !== 'pay.wave.com') {
                throw new UnexpectedValueException('Wave returned an incomplete checkout session.');
            }

            $link->forceFill([
                'provider_session_id' => $session['id'],
                'checkout_url' => $session['wave_launch_url'],
                'status' => 'pending',
                'expires_at' => isset($session['when_expires'])
                    ? Carbon::parse($session['when_expires'])
                    : now()->addMinutes(30),
            ])->save();

            $this->audit->record('payment_link.created', 'online_payment_link', $link->id, [
                'reservation_id' => $link->reservation_id,
                'provider' => $link->provider,
                'amount_xof' => (float) $link->amount_xof,
            ]);
        } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
            $link->forceFill(['status' => 'failed'])->save();
            $this->audit->record('payment_link.creation_failed', 'online_payment_link', $link->id, [
                'provider' => 'wave',
            ]);
            Log::error('Wave checkout session creation failed.', [
                'online_payment_link_id' => $link->id,
                'exception' => $exception::class,
                'code' => $exception->getCode(),
            ]);

            throw ValidationException::withMessages([
                'provider' => 'Wave n’a pas pu créer le lien de paiement. Vérifiez la configuration ou réessayez.',
            ]);
        }

        return $link->refresh();
    }

    private function expireActiveLink(OnlinePaymentLink $link): void
    {
        try {
            Http::acceptJson()
                ->withToken((string) config('services.wave.api_key'))
                ->timeout(15)
                ->post(rtrim((string) config('services.wave.base_url'), '/')
                    .'/v1/checkout/sessions/'.rawurlencode((string) $link->provider_session_id).'/expire')
                ->throw();

            $link->forceFill(['status' => 'expired'])->save();
            $this->audit->record('payment_link.expired', 'online_payment_link', $link->id, [
                'provider' => 'wave',
                'reason' => 'balance_changed',
            ]);
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Wave checkout session could not be expired before issuing a replacement.', [
                'online_payment_link_id' => $link->id,
                'exception' => $exception::class,
                'code' => $exception->getCode(),
            ]);

            try {
                $this->refresh($link);
            } catch (PaymentProviderException) {
                throw ValidationException::withMessages([
                    'provider' => 'Wave n’a pas pu invalider le lien actif. Son statut doit être vérifié avant d’en créer un autre.',
                ]);
            }

            if ($link->fresh()->status === 'pending') {
                throw ValidationException::withMessages([
                    'provider' => 'Le lien Wave est toujours actif. Son statut doit être vérifié avant d’en créer un autre.',
                ]);
            }
        }
    }

    public function refresh(OnlinePaymentLink $link): OnlinePaymentLink
    {
        if ($link->status !== 'pending') {
            return $link;
        }

        $apiKey = config('services.wave.api_key');
        if (! is_string($apiKey) || $apiKey === '' || ! $link->provider_session_id) {
            throw new PaymentProviderException('Wave verification is not configured.');
        }

        try {
            $response = Http::acceptJson()
                ->withToken($apiKey)
                ->timeout(15)
                ->get(rtrim((string) config('services.wave.base_url'), '/').'/v1/checkout/sessions/'.rawurlencode($link->provider_session_id))
                ->throw();
            $session = $response->json();
        } catch (ConnectionException|RequestException $exception) {
            Log::warning('Wave checkout status could not be retrieved.', [
                'online_payment_link_id' => $link->id,
                'exception' => $exception::class,
                'code' => $exception->getCode(),
            ]);

            throw new PaymentProviderException('Wave checkout status could not be retrieved.', previous: $exception);
        }

        if (! is_array($session)
            || ($session['id'] ?? null) !== $link->provider_session_id
            || ($session['client_reference'] ?? null) !== $link->order_id
            || strtoupper((string) ($session['currency'] ?? '')) !== 'XOF'
            || ! is_numeric($session['amount'] ?? null)
            || abs((float) $session['amount'] - (float) $link->amount_xof) > 0.001) {
            Log::error('Wave checkout verification did not match the stored payment link.', [
                'online_payment_link_id' => $link->id,
            ]);

            throw new PaymentProviderException('Wave checkout details do not match the payment link.');
        }

        if (($session['checkout_status'] ?? null) === 'complete'
            && ($session['payment_status'] ?? null) === 'succeeded') {
            $this->recordSuccessfulPayment($link, $session);
        } elseif (($session['checkout_status'] ?? null) === 'expired') {
            $link->forceFill(['status' => 'expired'])->save();
        } elseif (($session['payment_status'] ?? null) === 'cancelled') {
            $link->forceFill(['status' => 'failed'])->save();
        }

        return $link->refresh();
    }

    private function recordSuccessfulPayment(OnlinePaymentLink $link, array $session): void
    {
        $transactionId = $session['transaction_id'] ?? null;
        if (! is_string($transactionId) || $transactionId === '') {
            throw new PaymentProviderException('Wave did not return a transaction identifier.');
        }

        DB::transaction(function () use ($link, $session, $transactionId): void {
            $lockedLink = OnlinePaymentLink::query()->lockForUpdate()->findOrFail($link->id);
            if ($lockedLink->payment_id !== null || $lockedLink->status === 'paid') {
                return;
            }

            $reservation = Reservation::query()->lockForUpdate()->findOrFail($lockedLink->reservation_id);
            $paidAt = isset($session['when_completed'])
                ? Carbon::parse($session['when_completed'])
                : now();

            $payment = Payment::query()->create([
                'reservation_id' => $reservation->id,
                'recorded_by' => $lockedLink->created_by,
                'amount' => $lockedLink->amount_xof,
                'currency' => 'XOF',
                'exchange_rate' => 1,
                'amount_xof' => $lockedLink->amount_xof,
                'method' => 'wave',
                'is_deposit' => false,
                'paid_at' => $paidAt,
                'reference' => $transactionId,
            ]);

            $lockedLink->forceFill([
                'payment_id' => $payment->id,
                'provider_transaction_id' => $transactionId,
                'status' => 'paid',
                'paid_at' => $paidAt,
            ])->save();

            $this->audit->record('payment.online_received', 'payment', $payment->id, [
                'reservation_id' => $reservation->id,
                'provider' => 'wave',
                'amount_xof' => (float) $payment->amount_xof,
                'transaction_id' => $transactionId,
            ]);
        });
    }
}
