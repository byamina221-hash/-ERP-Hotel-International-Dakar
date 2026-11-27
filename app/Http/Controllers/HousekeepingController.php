<?php

namespace App\Http\Controllers;

use App\Models\HousekeepingTask;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class HousekeepingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['date' => ['nullable', 'date']]);
        $date = Carbon::parse($filters['date'] ?? today()->toDateString());

        return view('housekeeping.index', [
            'date' => $date,
            'tasks' => HousekeepingTask::with(['room.type', 'reservation.client', 'assignee'])
                ->whereDate('task_date', $date)
                ->where('status', '!=', 'annulee')
                ->where(function ($query): void {
                    $query->where('task_type', '!=', 'preparation_arrivee')
                        ->orWhereHas('reservation', fn ($reservation) => $reservation->where('status', 'attendue'));
                })
                ->where(function ($query): void {
                    $query->where('task_type', '!=', 'entretien_leger')
                        ->orWhereHas('reservation', fn ($reservation) => $reservation
                            ->where('status', 'en_cours')
                            ->where('light_housekeeping_consent', true));
                })
                ->orderByRaw("CASE task_type WHEN 'remise_en_etat' THEN 0 WHEN 'preparation_arrivee' THEN 1 ELSE 2 END")
                ->orderByRaw("CASE priority WHEN 'haute' THEN 0 WHEN 'normale' THEN 1 ELSE 2 END")
                ->orderBy('room_id')
                ->orderBy('created_at')->get(),
        ]);
    }

    public function complete(HousekeepingTask $task, AuditService $audit): RedirectResponse
    {
        DB::transaction(function () use ($task, $audit): void {
            $task = HousekeepingTask::query()->lockForUpdate()->findOrFail($task->id);
            if ($task->status !== 'a_faire') {
                abort(409, 'Cette tâche de ménage est déjà terminée.');
            }

            $room = Room::query()->lockForUpdate()->findOrFail($task->room_id);
            if ($task->task_type === 'preparation_arrivee') {
                $reservation = Reservation::query()->lockForUpdate()->findOrFail($task->reservation_id);
                if ($reservation->status !== 'attendue' || ! $reservation->arrival_date->isToday() || ! $task->task_date->isToday()) {
                    abort(409, 'La préparation est possible uniquement le jour prévu de l’arrivée.');
                }
                if (in_array($room->state, ['a_nettoyer', 'occupee'], true)) {
                    abort(409, 'La chambre doit d’abord être libérée et nettoyée après le séjour précédent.');
                }
            }
            if ($task->task_type === 'entretien_leger') {
                $reservation = Reservation::query()->lockForUpdate()->findOrFail($task->reservation_id);
                if ($reservation->status !== 'en_cours' || ! $reservation->light_housekeeping_consent) {
                    abort(409, 'L’entretien léger nécessite un séjour en cours et l’accord du client.');
                }
            }

            $task->update([
                'status' => 'propre',
                'assigned_to' => auth()->id(),
                'completed_at' => now(),
            ]);
            if ($task->task_type === 'remise_en_etat') {
                $arrivalToday = $room->reservations()
                    ->whereDate('arrival_date', today())->where('status', 'attendue')->exists();
                $room->update(['state' => $arrivalToday ? 'reservee' : 'libre']);
            } elseif ($task->task_type === 'preparation_arrivee') {
                $room->update(['state' => 'reservee']);
            }
            $audit->record('housekeeping.completed', 'housekeeping_task', $task->id);
        });

        return back()->with(
            'success',
            match ($task->task_type) {
                'remise_en_etat' => 'Chambre marquée propre et disponible.',
                'preparation_arrivee' => 'Chambre propre et prête pour l’arrivée.',
                default => 'Entretien léger terminé. La chambre reste occupée.',
            }
        );
    }
}
