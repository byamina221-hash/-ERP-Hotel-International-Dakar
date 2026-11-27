<?php

namespace App\Http\Controllers;

use App\Models\HousekeepingTask;
use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if (auth()->user()->hasRole('etage')) {
            return redirect()->route('housekeeping.index');
        }

        $filters = $request->validate(['period' => ['nullable', Rule::in(['day', 'week', 'month'])]]);
        $period = $filters['period'] ?? 'day';
        $rangeStart = match ($period) {
            'week' => today()->startOfWeek(),
            'month' => today()->startOfMonth(),
            default => today(),
        };
        $rangeEnd = match ($period) {
            'week' => $rangeStart->copy()->addWeek(),
            'month' => $rangeStart->copy()->addMonth(),
            default => $rangeStart->copy()->addDay(),
        };
        $rangeDays = (int) $rangeStart->diffInDays($rangeEnd);
        $today = today();
        $roomCount = Room::where('is_active', true)->count();
        $periodReservations = Reservation::whereDate('arrival_date', '<', $rangeEnd->toDateString())
            ->whereDate('departure_date', '>', $rangeStart->toDateString())
            ->where('status', '!=', 'annulee')
            ->get(['room_id', 'arrival_date', 'departure_date']);
        $occupiedRoomNights = 0;
        for ($date = $rangeStart->copy(); $date < $rangeEnd; $date->addDay()) {
            $occupiedRoomNights += $periodReservations
                ->filter(fn (Reservation $reservation) => $reservation->arrival_date <= $date
                    && $reservation->departure_date > $date)
                ->pluck('room_id')->unique()->count();
        }

        return view('dashboard', [
            'roomCount' => $roomCount,
            'period' => $period,
            'periodLabel' => ['day' => 'Aujourd’hui', 'week' => 'Cette semaine', 'month' => 'Ce mois'][$period],
            'occupiedRoomNights' => $occupiedRoomNights,
            'occupancy' => $roomCount && $rangeDays ? round($occupiedRoomNights * 100 / ($roomCount * $rangeDays)) : 0,
            'arrivals' => Reservation::with(['client', 'room.type'])
                ->whereDate('arrival_date', $today)
                ->where('status', 'attendue')->orderBy('arrival_time')->get(),
            'departures' => Reservation::with(['client', 'room'])
                ->whereDate('departure_date', $today)
                ->where('status', 'en_cours')->get(),
            'tasks' => HousekeepingTask::with('room')->whereDate('task_date', $today)
                ->where('status', 'a_faire')->orderByRaw("CASE priority WHEN 'haute' THEN 0 WHEN 'normale' THEN 1 ELSE 2 END")
                ->get(),
            'revenue' => DB::table('payments')->where('paid_at', '>=', $rangeStart)
                ->where('paid_at', '<', $rangeEnd)->sum('amount_xof'),
            'revenueByCurrency' => DB::table('payments')->select('currency', DB::raw('SUM(amount) as total'))
                ->where('paid_at', '>=', $rangeStart)->where('paid_at', '<', $rangeEnd)
                ->groupBy('currency')->pluck('total', 'currency'),
            'recentReservations' => Reservation::with(['client', 'room'])
                ->latest()->limit(5)->get(),
        ]);
    }
}
