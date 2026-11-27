<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentProviderException;
use App\Models\OnlinePaymentLink;
use App\Models\Reservation;
use App\Services\OnlinePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnlinePaymentController extends Controller
{
    public function store(Request $request, Reservation $reservation, OnlinePaymentService $payments): RedirectResponse
    {
        $request->validate([
            'provider' => ['required', 'in:wave'],
        ]);

        $link = $payments->createWaveLink($reservation, $request->user());

        return redirect()->route('reservations.show', $reservation)
            ->with('success', 'Lien Wave prêt à être envoyé au client.');
    }

    public function refresh(OnlinePaymentLink $link, OnlinePaymentService $payments): RedirectResponse
    {
        try {
            $link = $payments->refresh($link);
        } catch (PaymentProviderException) {
            return back()->withErrors([
                'provider' => 'Wave n’a pas pu confirmer le statut. Aucun paiement n’a été enregistré ; réessayez dans quelques instants.',
            ]);
        }

        $message = $link->status === 'paid'
            ? 'Paiement Wave confirmé et enregistré.'
            : 'Wave n’a pas encore confirmé ce paiement.';

        return redirect()->route('reservations.show', $link->reservation_id)->with('success', $message);
    }

    public function result(string $orderId, OnlinePaymentService $payments): View
    {
        $link = OnlinePaymentLink::query()->where('order_id', $orderId)->firstOrFail();
        $verificationError = false;

        try {
            $link = $payments->refresh($link);
        } catch (PaymentProviderException) {
            $verificationError = true;
        }

        return view('online-payments.result', compact('link', 'verificationError'));
    }
}
