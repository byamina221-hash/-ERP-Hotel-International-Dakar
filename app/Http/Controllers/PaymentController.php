<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Reservation;
use App\Services\PaymentService;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(): View
    {
        return view('payments.index', [
            'payments' => Payment::with(['reservation.client', 'reservation.room', 'recorder'])
                ->latest('paid_at')->paginate(20),
            'reservations' => Reservation::with(['client', 'room', 'payments'])
                ->whereNotIn('status', ['annulee'])
                ->latest('arrival_date')->limit(100)->get(),
            'exchangeRate' => (float) \Illuminate\Support\Facades\DB::table('hotel_settings')
                ->where('key', 'eur_exchange_rate')->value('value'),
        ]);
    }

    public function store(Request $request, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'reservation_id' => ['required', 'exists:reservations,id'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', Rule::in(['XOF', 'EUR'])],
            'method' => ['required', Rule::in(['carte', 'virement', 'cheque', 'especes', 'autre'])],
            'paid_at' => ['required', 'date'],
            'client_timezone' => ['nullable', 'timezone'],
            'is_deposit' => ['nullable', 'boolean'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $hotelTimeZone = config('app.timezone', 'Africa/Dakar');
        $paidAt = Carbon::parse($data['paid_at'], $data['client_timezone'] ?? $hotelTimeZone)
            ->setTimezone($hotelTimeZone);
        if ($paidAt->greaterThan(now($hotelTimeZone))) {
            throw ValidationException::withMessages([
                'paid_at' => 'La date et l’heure du paiement ne peuvent pas être dans le futur.',
            ]);
        }
        $data['paid_at'] = $paidAt;

        $payments->record(Reservation::findOrFail($data['reservation_id']), $data, $request->user());

        return redirect()->route('payments.index')->with('success', 'Paiement enregistré.');
    }
}
