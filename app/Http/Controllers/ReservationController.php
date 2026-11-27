<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\ReservationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservations)
    {
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:120'],
            'channel' => ['nullable', Rule::in(['telephone', 'sur_place', 'booking', 'site_web', 'whatsapp'])],
            'all' => ['nullable', 'boolean'],
        ]);
        $defaultStart = auth()->user()->hasRole('reception', 'chef_reception')
            ? today()
            : now()->startOfMonth();
        $start = isset($filters['from']) ? \Illuminate\Support\Carbon::parse($filters['from']) : $defaultStart;
        $end = isset($filters['to']) ? \Illuminate\Support\Carbon::parse($filters['to']) : $start->copy()->addDays(13);
        $viewAll = (bool) ($filters['all'] ?? false);

        $timelineReservations = $this->reservationQuery($filters)
            ->whereDate('arrival_date', '<=', $end)
            ->whereDate('departure_date', '>=', $start)
            ->orderBy('arrival_date')->get();
        $reservations = $viewAll
            ? $this->reservationQuery($filters)->orderBy('arrival_date')->get()
            : $timelineReservations;

        return view('reservations.index', [
            'reservations' => $reservations,
            'timelineReservations' => $timelineReservations,
            'rooms' => Room::with('type')->where('is_active', true)->orderBy('number')->get(),
            'clients' => Client::orderBy('last_name')->orderBy('first_name')->get(),
            'start' => $start,
            'end' => $end,
            'viewAll' => $viewAll,
        ]);
    }

    public function show(Reservation $reservation): View
    {
        $waveKeyConfigured = filled(config('services.wave.api_key'));
        $waveHttpsConfigured = Str::startsWith((string) config('app.url'), 'https://');

        return view('reservations.show', [
            'reservation' => $reservation->load([
                'client',
                'room.type',
                'payments.recorder',
                'onlinePaymentLinks',
            ]),
            'wavePaymentReadiness' => match (true) {
                ! $waveKeyConfigured && ! $waveHttpsConfigured => 'missing_api_key_and_https',
                ! $waveKeyConfigured => 'missing_api_key',
                ! $waveHttpsConfigured => 'https_required',
                default => 'ready',
            },
        ]);
    }

    private function reservationQuery(array $filters): Builder
    {
        return Reservation::with(['client', 'room.type', 'payments'])
            ->when(isset($filters['search']), function (Builder $query) use ($filters): void {
                $term = $filters['search'];
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('reference', 'like', "%{$term}%")
                        ->orWhereHas('client', fn (Builder $client) => $client->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%")
                            ->orWhere('phone', 'like', "%{$term}%"))
                        ->orWhereHas('room', fn (Builder $room) => $room->where('number', 'like', "%{$term}%"));
                });
            })
            ->when(isset($filters['channel']), fn (Builder $query) => $query->where('channel', $filters['channel']));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'room_id' => ['required', 'exists:rooms,id'],
            'channel' => ['required', Rule::in(['telephone', 'sur_place', 'booking', 'site_web', 'whatsapp'])],
            'arrival_date' => ['required', 'date', 'after_or_equal:today'],
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'departure_date' => ['required', 'date', 'after:arrival_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $reservation = $this->reservations->create($data, $request->user());

        return redirect()->route('reservations.index')->with('success', "Réservation {$reservation->reference} créée.");
    }

    public function update(Request $request, Reservation $reservation): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'exists:clients,id'],
            'room_id' => ['required', 'exists:rooms,id'],
            'channel' => ['required', Rule::in(['telephone', 'sur_place', 'booking', 'site_web', 'whatsapp'])],
            'arrival_date' => ['required', 'date', 'after_or_equal:today'],
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'departure_date' => ['required', 'date', 'after:arrival_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->reservations->update($reservation, $data);

        return back()->with('success', 'Réservation mise à jour.');
    }

    public function transition(Request $request, Reservation $reservation, string $action): RedirectResponse
    {
        abort_unless(in_array($action, ['check-in', 'check-out', 'annuler'], true), 404);

        if ($action === 'check-in') {
            $data = $request->validate([
                'check_in_time' => ['required', 'date_format:H:i'],
                'client_timezone' => ['nullable', 'timezone'],
                'light_housekeeping_consent' => ['nullable', 'boolean'],
            ]);
            $document = $this->reservations->checkIn(
                $reservation,
                $request->user(),
                $data['check_in_time'],
                $request->boolean('light_housekeeping_consent'),
                $data['client_timezone'] ?? null
            );

            return redirect()->route('documents.show', $document)
                ->with('success', 'Arrivée enregistrée. La fiche d’arrivée est prête à imprimer.');
        }

        if ($action === 'check-out') {
            $data = $request->validate([
                'confirm_unpaid_balance' => ['nullable', 'boolean'],
            ]);
            $document = $this->reservations->checkOut(
                $reservation,
                $request->user(),
                (bool) ($data['confirm_unpaid_balance'] ?? false)
            );

            return redirect()->route('documents.show', $document)
                ->with('success', 'Départ enregistré. La facture est prête à imprimer.');
        }

        $this->reservations->cancel($reservation);

        return back()->with('success', 'Le statut de la réservation a été mis à jour.');
    }
}
