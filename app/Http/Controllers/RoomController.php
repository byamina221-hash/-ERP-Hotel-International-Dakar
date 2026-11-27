<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\RoomType;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoomController extends Controller
{
    public function index(): View
    {
        return view('rooms.index', [
            'rooms' => Room::with('type')->orderBy('number')->get(),
            'types' => RoomType::orderBy('name')->get(),
        ]);
    }

    public function storeType(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:room_types,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'nightly_rate' => ['required', 'numeric', 'min:0'],
            'capacity' => ['required', 'integer', 'min:1', 'max:20'],
        ]);
        $type = RoomType::create($data);
        $audit->record('room_type.created', 'room_type', $type->id);

        return back()->with('success', 'Type de chambre créé.');
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:20', 'unique:rooms,number'],
            'room_type_id' => ['required', 'exists:room_types,id'],
            'floor' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        $room = Room::create($data);
        $audit->record('room.created', 'room', $room->id);

        return back()->with('success', 'Chambre ajoutée.');
    }

    public function updateRate(Request $request, RoomType $type, AuditService $audit): RedirectResponse
    {
        $data = $request->validate(['nightly_rate' => ['required', 'numeric', 'min:0']]);
        $type->update($data);
        $audit->record('room_type.rate_updated', 'room_type', $type->id);

        return back()->with('success', 'Tarif mis à jour. Les réservations déjà créées conservent leur tarif enregistré.');
    }
}
