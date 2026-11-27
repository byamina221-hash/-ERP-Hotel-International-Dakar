<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HotelDocumentController;
use App\Http\Controllers\HousekeepingController;
use App\Http\Controllers\OnlinePaymentController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TeamNoteController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    $destination = match (auth()->user()->role?->code) {
        'etage' => 'housekeeping.index',
        'reception' => 'reservations.index',
        default => 'dashboard',
    };

    return redirect()->route($destination);
});

Route::middleware('guest')->group(function (): void {
    Route::get('/connexion', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/connexion', [AuthController::class, 'login'])->name('login.store');
});

Route::get('/paiement-en-ligne/retour/{orderId}', [OnlinePaymentController::class, 'result'])
    ->whereAlphaNumeric('orderId')
    ->name('online-payments.result');

Route::middleware('auth')->group(function (): void {
    Route::post('/deconnexion', [AuthController::class, 'logout'])->name('logout');
    Route::get('/mon-compte', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/mon-compte/mot-de-passe', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::middleware('role:chef_reception,direction')->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    });

    Route::get('/reservations', [ReservationController::class, 'index'])
        ->middleware('role:reception,chef_reception,direction')->name('reservations.index');
    Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])
        ->middleware('role:reception,chef_reception,direction')->name('reservations.show');
    Route::get('/chambres', [RoomController::class, 'index'])
        ->middleware('role:reception,chef_reception,direction')->name('rooms.index');
    Route::get('/menage', [HousekeepingController::class, 'index'])
        ->middleware('role:reception,chef_reception,etage,direction')->name('housekeeping.index');

    Route::middleware('role:reception,chef_reception')->group(function (): void {
        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::put('/reservations/{reservation}', [ReservationController::class, 'update'])->name('reservations.update');
        Route::post('/reservations/{reservation}/{action}', [ReservationController::class, 'transition'])
            ->whereIn('action', ['check-in', 'check-out', 'annuler'])->name('reservations.transition');
        Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
        Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
        Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
        Route::get('/paiements', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('/paiements', [PaymentController::class, 'store'])->name('payments.store');
        Route::post('/reservations/{reservation}/documents/{type}', [HotelDocumentController::class, 'create'])
            ->whereIn('type', ['devis', 'confirmation', 'facture'])->name('documents.create');
        Route::post('/reservations/{reservation}/liens-paiement', [OnlinePaymentController::class, 'store'])
            ->name('online-payments.store');
        Route::post('/liens-paiement/{link}/verifier', [OnlinePaymentController::class, 'refresh'])
            ->name('online-payments.refresh');
        Route::get('/notes-equipe', [TeamNoteController::class, 'index'])->name('notes.index');
        Route::post('/notes-equipe', [TeamNoteController::class, 'store'])->name('notes.store');
    });

    Route::post('/menage/{task}/propre', [HousekeepingController::class, 'complete'])
        ->middleware('role:chef_reception,etage')->name('housekeeping.complete');

    Route::middleware('role:chef_reception,direction')->group(function (): void {
        Route::post('/chambres/types', [RoomController::class, 'storeType'])->name('rooms.types.store');
        Route::post('/chambres', [RoomController::class, 'store'])->name('rooms.store');
        Route::put('/chambres/types/{type}/tarif', [RoomController::class, 'updateRate'])->name('rooms.types.rate');
        Route::get('/parametres', [SettingsController::class, 'index'])->name('settings.index');
        Route::put('/parametres', [SettingsController::class, 'update'])->name('settings.update');
    });

    Route::middleware('role:direction')->group(function (): void {
        Route::get('/utilisateurs', [UserController::class, 'index'])->name('users.index');
        Route::post('/utilisateurs', [UserController::class, 'store'])->name('users.store');
        Route::patch('/utilisateurs/{user}/statut', [UserController::class, 'toggle'])->name('users.toggle');
        Route::put('/utilisateurs/{user}/mot-de-passe', [UserController::class, 'resetPassword'])->name('users.password');
    });

    Route::middleware('role:reception,chef_reception,direction')->group(function (): void {
        Route::get('/documents/{document}', [HotelDocumentController::class, 'show'])->name('documents.show');
    });
});
