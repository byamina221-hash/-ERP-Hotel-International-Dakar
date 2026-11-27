<?php

namespace App\Services;

use App\Models\HotelDocument;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function create(array $data, User $user): Reservation
    {
        return DB::transaction(function () use ($data, $user): Reservation {
            $room = Room::with('type')->lockForUpdate()->findOrFail($data['room_id']);
            if (! $room->is_active) {
                throw ValidationException::withMessages(['room_id' => 'Cette chambre est désactivée.']);
            }

            if ($this->hasConflict($room, $data['arrival_date'], $data['departure_date'])) {
                throw ValidationException::withMessages([
                    'room_id' => 'Cette chambre est déjà réservée sur tout ou partie de ces dates.',
                ]);
            }

            if ($data['arrival_date'] === today()->toDateString() && $room->state !== 'libre') {
                throw ValidationException::withMessages([
                    'room_id' => 'Cette chambre n’est pas disponible aujourd’hui : vérifiez son état.',
                ]);
            }

            $pricing = $this->calculatePrice($room, $data);
            do {
                $reference = 'RES-'.now()->format('Y').'-'.Str::upper(Str::random(5));
            } while (Reservation::where('reference', $reference)->exists());
            $reservation = Reservation::create([
                'reference' => $reference,
                'client_id' => $data['client_id'],
                'room_id' => $room->id,
                'created_by' => $user->id,
                'channel' => $data['channel'],
                'arrival_date' => $data['arrival_date'],
                'arrival_time' => $data['arrival_time'] ?? null,
                'departure_date' => $data['departure_date'],
                'status' => 'attendue',
                'nightly_rate' => $pricing['nightly_rate'],
                'early_checkin_fee' => $pricing['early_checkin_fee'],
                'total_amount' => $pricing['total_amount'],
                'currency' => 'XOF',
                'notes' => $data['notes'] ?? null,
            ]);
            $this->syncArrivalPreparationTask($reservation);

            if ($data['arrival_date'] === today()->toDateString()) {
                $room->update(['state' => 'reservee']);
            }

            $this->audit->record('reservation.created', 'reservation', $reservation->id, [
                'reference' => $reference,
                'arrival' => $data['arrival_date'],
                'departure' => $data['departure_date'],
            ]);

            return $reservation;
        });
    }

    public function update(Reservation $reservation, array $data): Reservation
    {
        return DB::transaction(function () use ($reservation, $data): Reservation {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->status !== 'attendue') {
                throw ValidationException::withMessages([
                    'reservation' => 'Seule une réservation attendue peut être modifiée.',
                ]);
            }

            $room = Room::with('type')->lockForUpdate()->findOrFail($data['room_id']);
            if (! $room->is_active) {
                throw ValidationException::withMessages(['room_id' => 'Cette chambre est désactivée.']);
            }
            if ($this->hasConflict($room, $data['arrival_date'], $data['departure_date'], $reservation->id)) {
                throw ValidationException::withMessages([
                    'room_id' => 'Cette chambre est déjà réservée sur tout ou partie de ces dates.',
                ]);
            }

            $oldRoomId = (int) $reservation->room_id;
            $oldArrivalDate = $reservation->arrival_date->toDateString();
            $oldArrivalIsToday = $reservation->arrival_date->isToday();
            $newArrivalIsToday = $data['arrival_date'] === today()->toDateString();
            if ($newArrivalIsToday && $room->id !== $oldRoomId && $room->state !== 'libre') {
                throw ValidationException::withMessages([
                    'room_id' => 'Cette chambre n’est pas disponible aujourd’hui : vérifiez son état.',
                ]);
            }
            if ($newArrivalIsToday && $room->state === 'a_nettoyer') {
                throw ValidationException::withMessages([
                    'room_id' => 'La chambre doit être marquée propre avant son attribution.',
                ]);
            }

            $pricing = $this->calculatePrice($room, $data);
            $reservation->update([
                'client_id' => $data['client_id'],
                'room_id' => $room->id,
                'channel' => $data['channel'],
                'arrival_date' => $data['arrival_date'],
                'arrival_time' => $data['arrival_time'] ?? null,
                'departure_date' => $data['departure_date'],
                'nightly_rate' => $pricing['nightly_rate'],
                'early_checkin_fee' => $pricing['early_checkin_fee'],
                'total_amount' => $pricing['total_amount'],
                'notes' => $data['notes'] ?? null,
            ]);
            $this->syncArrivalPreparationTask(
                $reservation,
                $oldRoomId !== $room->id || $oldArrivalDate !== $data['arrival_date']
            );

            if ($oldArrivalIsToday && (! $newArrivalIsToday || $room->id !== $oldRoomId)) {
                $oldRoomHasArrival = Reservation::where('room_id', $oldRoomId)
                    ->where('id', '!=', $reservation->id)
                    ->whereDate('arrival_date', today())
                    ->whereIn('status', ['attendue', 'en_cours'])->exists();
                if (! $oldRoomHasArrival) {
                    Room::whereKey($oldRoomId)->where('state', 'reservee')->update(['state' => 'libre']);
                }
            }
            if ($newArrivalIsToday) {
                $room->update(['state' => 'reservee']);
            }

            $this->audit->record('reservation.updated', 'reservation', $reservation->id);

            return $reservation;
        });
    }

    public function checkIn(
        Reservation $reservation,
        User $user,
        string $actualTime,
        bool $lightHousekeepingConsent,
        ?string $clientTimeZone = null
    ): HotelDocument
    {
        return DB::transaction(function () use ($reservation, $user, $actualTime, $lightHousekeepingConsent, $clientTimeZone): HotelDocument {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->status !== 'attendue' || ! $reservation->arrival_date->isToday()) {
                throw ValidationException::withMessages([
                    'reservation' => 'Le check-in est possible uniquement le jour prévu pour une réservation attendue.',
                ]);
            }

            $room = Room::query()->lockForUpdate()->findOrFail($reservation->room_id);
            if (in_array($room->state, ['a_nettoyer', 'occupee'], true)) {
                throw ValidationException::withMessages([
                    'reservation' => 'La chambre doit être propre et disponible avant le check-in.',
                ]);
            }
            $preparationTask = $reservation->housekeepingTasks()
                ->where('task_type', 'preparation_arrivee')
                ->lockForUpdate()
                ->first();
            if (! $preparationTask || $preparationTask->status !== 'propre') {
                throw ValidationException::withMessages([
                    'reservation' => 'Le service d’étage doit marquer la chambre propre avant le check-in.',
                ]);
            }

            $timeZone = config('app.timezone', 'Africa/Dakar');
            $clientTimeZone = $clientTimeZone ?: $timeZone;
            $checkedInAt = Carbon::createFromFormat(
                '!Y-m-d H:i',
                $reservation->arrival_date->toDateString().' '.$actualTime,
                $clientTimeZone
            )->setTimezone($timeZone);
            if ($checkedInAt->greaterThan(now($timeZone))) {
                throw ValidationException::withMessages([
                    'check_in_time' => 'L’heure réelle d’arrivée ne peut pas être dans le futur.',
                ]);
            }

            $standardTime = DB::table('hotel_settings')->where('key', 'checkin_standard_time')->value('value') ?: '14:00';
            $hotelArrivalTime = $checkedInAt->format('H:i');
            $earlyFee = $hotelArrivalTime < $standardTime
                ? (float) (DB::table('hotel_settings')->where('key', 'early_checkin_fee')->value('value') ?? 0)
                : 0;
            $nights = $reservation->arrival_date->diffInDays($reservation->departure_date);
            $previousFee = (float) $reservation->early_checkin_fee;
            $previousTotal = (float) $reservation->total_amount;
            $reservation->update([
                'status' => 'en_cours',
                'checked_in_at' => $checkedInAt,
                'early_checkin_fee' => $earlyFee,
                'total_amount' => ((float) $reservation->nightly_rate * $nights) + $earlyFee,
                'light_housekeeping_consent' => $lightHousekeepingConsent,
            ]);
            $room->update(['state' => 'occupee']);

            if ($reservation->light_housekeeping_consent) {
                $serviceDate = today()->addDay();
                while ($serviceDate < $reservation->departure_date) {
                    $reservation->housekeepingTasks()->firstOrCreate(
                        ['task_date' => $serviceDate->toDateString(), 'task_type' => 'entretien_leger'],
                        [
                            'room_id' => $reservation->room_id,
                            'priority' => 'normale',
                            'status' => 'a_faire',
                        ]
                    );
                    $serviceDate->addDay();
                }
            }

            $arrivalDocument = $reservation->documents()->firstOrCreate(
                ['type' => 'fiche_arrivee'],
                [
                    'created_by' => $user->id,
                    'number' => 'ARR-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(3))),
                    'issued_on' => today(),
                ]
            );
            $this->audit->record('reservation.check_in', 'reservation', $reservation->id, [
                'checked_in_at' => $checkedInAt->toDateTimeString(),
                'previous_early_checkin_fee' => $previousFee,
                'previous_total_amount' => $previousTotal,
                'early_checkin_fee' => $earlyFee,
                'light_housekeeping_consent' => $reservation->light_housekeeping_consent,
            ]);
            if ($arrivalDocument->wasRecentlyCreated) {
                $this->audit->record('document.created', 'hotel_document', $arrivalDocument->id);
            }

            return $arrivalDocument;
        });
    }

    public function checkOut(Reservation $reservation, User $user, bool $confirmUnpaidBalance): HotelDocument
    {
        return DB::transaction(function () use ($reservation, $user, $confirmUnpaidBalance): HotelDocument {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->status !== 'en_cours') {
                throw ValidationException::withMessages([
                    'reservation' => 'Seul un séjour en cours peut être clôturé.',
                ]);
            }

            $paidAmount = (float) $reservation->payments()->sum('amount_xof');
            $balance = max(0, (float) $reservation->total_amount - $paidAmount);
            if ($balance > 0.01 && ! $confirmUnpaidBalance) {
                throw ValidationException::withMessages([
                    'confirm_unpaid_balance' => 'Un solde de '.number_format($balance, 0, ',', ' ').
                        ' XOF reste à payer. Enregistrez le règlement ou confirmez explicitement la clôture avec ce solde dû.',
                ]);
            }

            $reservation->update(['status' => 'terminee', 'checked_out_at' => now()]);
            $reservation->room()->update(['state' => 'a_nettoyer']);
            $reservation->housekeepingTasks()->firstOrCreate(
                ['task_date' => today(), 'task_type' => 'remise_en_etat'],
                ['room_id' => $reservation->room_id, 'priority' => 'haute', 'status' => 'a_faire']
            );
            $cancelledLightTasks = $reservation->housekeepingTasks()
                ->where('task_type', 'entretien_leger')
                ->where('status', 'a_faire')
                ->whereDate('task_date', '>=', today())
                ->update(['status' => 'annulee', 'updated_at' => now()]);
            $invoice = $reservation->documents()->create([
                'created_by' => $user->id,
                'type' => 'facture',
                'number' => 'FAC-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(3))),
                'issued_on' => today(),
            ]);
            $this->audit->record('reservation.check_out', 'reservation', $reservation->id, [
                'balance_xof' => $balance,
                'confirmed_unpaid_balance' => $balance > 0.01 && $confirmUnpaidBalance,
                'cancelled_light_tasks' => $cancelledLightTasks,
            ]);
            $this->audit->record('document.created', 'hotel_document', $invoice->id);

            return $invoice;
        });
    }

    public function cancel(Reservation $reservation): void
    {
        DB::transaction(function () use ($reservation): void {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if (in_array($reservation->status, ['en_cours', 'terminee'], true)) {
                throw ValidationException::withMessages([
                    'reservation' => 'Un séjour commencé ou terminé ne peut pas être annulé.',
                ]);
            }

            $reservation->update(['status' => 'annulee']);
            if ($reservation->arrival_date->isToday()) {
                $hasAnotherArrival = Reservation::where('room_id', $reservation->room_id)
                    ->where('id', '!=', $reservation->id)
                    ->whereDate('arrival_date', today())
                    ->whereIn('status', ['attendue', 'en_cours'])->exists();
                if (! $hasAnotherArrival) {
                    $reservation->room()->where('state', 'reservee')->update(['state' => 'libre']);
                }
            }
            $reservation->housekeepingTasks()
                ->where('task_type', 'preparation_arrivee')
                ->where('status', 'a_faire')
                ->update(['status' => 'annulee', 'updated_at' => now()]);
            $this->audit->record('reservation.cancelled', 'reservation', $reservation->id);
        });
    }

    private function syncArrivalPreparationTask(Reservation $reservation, bool $reset = false): void
    {
        $task = $reservation->housekeepingTasks()
            ->where('task_type', 'preparation_arrivee')
            ->first();

        if ($task && ! $reset) {
            return;
        }

        if ($task) {
            $task->update([
                'room_id' => $reservation->room_id,
                'task_date' => $reservation->arrival_date->toDateString(),
                'priority' => 'normale',
                'status' => 'a_faire',
                'assigned_to' => null,
                'completed_at' => null,
            ]);

            return;
        }

        $reservation->housekeepingTasks()->create([
            'room_id' => $reservation->room_id,
            'task_date' => $reservation->arrival_date->toDateString(),
            'priority' => 'normale',
            'status' => 'a_faire',
            'task_type' => 'preparation_arrivee',
        ]);
    }

    private function hasConflict(Room $room, string $arrival, string $departure, ?int $except = null): bool
    {
        return Reservation::query()
            ->where('room_id', $room->id)
            ->when($except, fn ($query) => $query->where('id', '!=', $except))
            ->whereNotIn('status', ['annulee', 'terminee'])
            ->whereDate('arrival_date', '<', $departure)
            ->whereDate('departure_date', '>', $arrival)
            ->exists();
    }

    /**
     * @return array{nightly_rate: float, early_checkin_fee: float, total_amount: float}
     */
    private function calculatePrice(Room $room, array $data): array
    {
        $nights = Carbon::parse($data['arrival_date'])->diffInDays(Carbon::parse($data['departure_date']));
        $standardTime = DB::table('hotel_settings')->where('key', 'checkin_standard_time')->value('value') ?: '14:00';
        $earlyFee = ($data['arrival_time'] ?? null) && $data['arrival_time'] < $standardTime
            ? (float) (DB::table('hotel_settings')->where('key', 'early_checkin_fee')->value('value') ?? 0)
            : 0;
        $nightlyRate = (float) $room->type->nightly_rate;

        return [
            'nightly_rate' => $nightlyRate,
            'early_checkin_fee' => $earlyFee,
            'total_amount' => ($nightlyRate * $nights) + $earlyFee,
        ];
    }
}
