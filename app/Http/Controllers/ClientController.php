<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $clients = Client::withCount('reservations')->with(['reservations' => fn ($query) => $query->latest()->limit(1)])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $term = $request->string('search')->toString();
                $query->where(fn ($query) => $query->where('first_name', 'like', "%{$term}%")
                    ->orWhere('last_name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%"));
            })
            ->orderBy('last_name')->paginate(15)->withQueryString();

        return view('clients.index', compact('clients'));
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'id_document_type' => ['nullable', 'string', 'max:40'],
            'id_document_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirm_duplicate' => ['nullable', 'boolean'],
        ]);
        $confirmDuplicate = $request->boolean('confirm_duplicate');
        unset($data['confirm_duplicate']);

        $similarClients = Client::query()
            ->whereRaw('LOWER(first_name) = ?', [mb_strtolower($data['first_name'])])
            ->whereRaw('LOWER(last_name) = ?', [mb_strtolower($data['last_name'])])
            ->when(! empty($data['phone']), fn ($query) => $query->orWhere('phone', $data['phone']))
            ->limit(5)
            ->get(['id', 'first_name', 'last_name', 'phone']);
        if ($similarClients->isNotEmpty() && ! $confirmDuplicate) {
            return back()->withInput()->with(
                'duplicateClients',
                $similarClients->map(fn (Client $client): array => [
                    'id' => $client->id,
                    'first_name' => $client->first_name,
                    'last_name' => $client->last_name,
                    'phone' => $client->phone,
                ])->all()
            )->with('warning', 'Un ou plusieurs clients similaires existent déjà. Vérifiez leur historique avant de confirmer la création.');
        }

        $client = Client::create($data);
        $audit->record('client.created', 'client', $client->id, [
            'possible_duplicate_ids' => $similarClients->pluck('id')->all(),
        ]);

        return redirect()->route('clients.index')
            ->with($similarClients->isNotEmpty() ? 'warning' : 'success', $similarClients->isNotEmpty()
                ? 'Fiche créée après confirmation du doublon.'
                : 'Fiche client créée.');
    }

    public function show(Request $request, Client $client): View
    {
        $client->load(['reservations.room.type', 'reservations.payments']);

        return $request->boolean('modal')
            ? view('clients.partials.details', compact('client'))
            : view('clients.show', compact('client'));
    }
}
