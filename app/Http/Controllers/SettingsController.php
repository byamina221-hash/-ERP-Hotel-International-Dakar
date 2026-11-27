<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $settings = DB::table('hotel_settings')->pluck('value', 'key');

        return view('settings.index', compact('settings'));
    }

    public function update(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'early_checkin_fee' => ['required', 'numeric', 'min:0'],
            'eur_exchange_rate' => ['required', 'numeric', 'gt:0'],
        ]);
        foreach ($data as $key => $value) {
            DB::table('hotel_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => (string) $value, 'updated_at' => now(), 'created_at' => now()]
            );
        }
        $audit->record('settings.updated', 'hotel_settings');

        return back()->with('success', 'Paramètres enregistrés.');
    }
}
