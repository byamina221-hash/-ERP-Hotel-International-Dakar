<?php

namespace App\Http\Controllers;

use App\Models\HotelDocument;
use App\Models\Reservation;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HotelDocumentController extends Controller
{
    public function create(Request $request, Reservation $reservation, string $type, AuditService $audit): RedirectResponse
    {
        abort_unless(in_array($type, ['devis', 'confirmation', 'facture'], true), 404);
        if ($type === 'facture') {
            abort_unless($reservation->status === 'terminee', 409, 'La facture est générée à la clôture du séjour.');
            $existingInvoice = $reservation->documents()->where('type', 'facture')->first();
            if ($existingInvoice) {
                return redirect()->route('documents.show', $existingInvoice);
            }
        }

        $document = $reservation->documents()->create([
            'created_by' => $request->user()->id,
            'type' => $type,
            'number' => strtoupper(substr($type, 0, 3)).'-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(3))),
            'issued_on' => today(),
        ]);
        $audit->record('document.created', 'hotel_document', $document->id);

        return redirect()->route('documents.show', $document);
    }

    public function show(HotelDocument $document): View
    {
        return view('documents.show', [
            'document' => $document->load('reservation.client', 'reservation.room.type', 'reservation.payments'),
        ]);
    }
}
