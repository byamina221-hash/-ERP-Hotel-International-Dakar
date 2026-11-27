<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $reservations = DB::table('reservations')
            ->where('status', 'attendue')
            ->whereDate('arrival_date', '>=', today()->toDateString())
            ->get(['id', 'room_id', 'arrival_date']);

        foreach ($reservations as $reservation) {
            $exists = DB::table('housekeeping_tasks')
                ->where('reservation_id', $reservation->id)
                ->where('task_type', 'preparation_arrivee')
                ->exists();

            if (! $exists) {
                DB::table('housekeeping_tasks')->insert([
                    'room_id' => $reservation->room_id,
                    'reservation_id' => $reservation->id,
                    'task_date' => $reservation->arrival_date,
                    'priority' => 'normale',
                    'status' => 'a_faire',
                    'task_type' => 'preparation_arrivee',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('housekeeping_tasks')
            ->where('task_type', 'preparation_arrivee')
            ->delete();
    }
};
