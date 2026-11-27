<?php

namespace App\Http\Controllers;

use App\Models\TransmissionNote;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeamNoteController extends Controller
{
    public function index(Request $request): View
    {
        $date = $request->date('date') ?? today();

        return view('notes.index', [
            'date' => $date,
            'notes' => TransmissionNote::with('author')
                ->whereDate('created_at', $date)->latest()->paginate(25)->withQueryString(),
        ]);
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validate(['content' => ['required', 'string', 'min:3', 'max:5000']]);
        $note = TransmissionNote::create(['user_id' => $request->user()->id, 'content' => $data['content']]);
        $audit->record('note.created', 'transmission_note', $note->id);

        return redirect()->route('notes.index')->with('success', 'Note de transmission ajoutée.');
    }
}
