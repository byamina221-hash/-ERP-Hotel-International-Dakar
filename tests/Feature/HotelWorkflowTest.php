<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\HousekeepingTask;
use App\Models\OnlinePaymentLink;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class HotelWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    private User $housekeeper;

    private Room $room;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->receptionist = User::create([
            'name' => 'Réception Test',
            'email' => 'reception@test.local',
            'password' => 'MotDePasseTest123!',
            'role_id' => Role::where('code', 'reception')->value('id'),
            'is_active' => true,
        ]);
        $this->housekeeper = User::create([
            'name' => 'Service d’étage Test',
            'email' => 'etage@test.local',
            'password' => 'MotDePasseTest123!',
            'role_id' => Role::where('code', 'etage')->value('id'),
            'is_active' => true,
        ]);
        $type = RoomType::create(['name' => 'Test', 'nightly_rate' => 30000, 'capacity' => 2]);
        $this->room = Room::create(['number' => '101', 'room_type_id' => $type->id]);
        $this->client = Client::create(['first_name' => 'Awa', 'last_name' => 'Diop', 'phone' => '770000000']);
        $this->actingAs($this->receptionist);
    }

    public function test_reception_login_and_root_route_stay_on_the_reception_planning(): void
    {
        auth()->logout();
        $this->post(route('login.store'), [
            'email' => $this->receptionist->email,
            'password' => 'MotDePasseTest123!',
        ])->assertRedirect(route('reservations.index'));

        $this->get('/')->assertRedirect(route('reservations.index'));
        $this->get(route('reservations.index'))
            ->assertOk()
            ->assertSee('Réception')
            ->assertSee('Mon compte')
            ->assertSee('Se déconnecter')
            ->assertSee('sidebar-close');
        $this->get(route('reservations.index', ['new' => 1]))
            ->assertOk()
            ->assertSee('data-open-on-load="true"', false);
    }

    public function test_overlapping_stays_are_rejected_but_checkout_day_can_be_rebooked(): void
    {
        $arrival = today()->addDays(3);
        $this->post(route('reservations.store'), $this->reservationData($arrival, $arrival->copy()->addDays(2)))
            ->assertRedirect(route('reservations.index'));

        $this->assertMatchesRegularExpression('/^RES-'.now()->format('Y').'-[A-Z0-9]{5}$/', Reservation::firstOrFail()->reference);
        $this->from(route('reservations.index'))
            ->post(route('reservations.store'), $this->reservationData($arrival->copy()->addDay(), $arrival->copy()->addDays(3)))
            ->assertSessionHasErrors('room_id');
        $this->assertDatabaseCount('reservations', 1);
        $this->post(route('reservations.store'), $this->reservationData($arrival->copy()->addDays(2), $arrival->copy()->addDays(4)))
            ->assertRedirect(route('reservations.index'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservations', 2);
    }

    public function test_check_in_check_out_and_housekeeping_update_the_room_state(): void
    {
        $this->post(route('reservations.store'), $this->reservationData(today(), today()->addDay()))
            ->assertRedirect(route('reservations.index'));
        $reservation = Reservation::firstOrFail();
        $this->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee('Imprimer la réservation')
            ->assertSee('Confirmer le check-in')
            ->assertSee('check_in_time');
        $this->get(route('reservations.show', ['reservation' => $reservation, 'print' => 1]))
            ->assertOk()
            ->assertSee('window.print()', false);
        $this->get(route('reservations.index'))
            ->assertOk()
            ->assertSee($reservation->reference)
            ->assertSee('<dialog', false)
            ->assertSee('data-open-dialog="reservation-dialog"', false)
            ->assertSee('data-client-dialog', false)
            ->assertDontSee('Imprimer')
            ->assertDontSee('>Paiement</a>', false)
            ->assertDontSee('Modifier')
            ->assertSee('Devis')
            ->assertDontSee('Confirmation</button>');
        $this->get(route('reservations.index', ['new' => 1]))
            ->assertOk()
            ->assertSee('data-open-on-load="true"', false);
        $this->get(route('clients.show', ['client' => $reservation->client, 'modal' => 1]))
            ->assertOk()
            ->assertSee('Historique des séjours')
            ->assertSee('Awa Diop')
            ->assertDontSee('<html', false);

        $preparationTask = $reservation->housekeepingTasks()
            ->where('task_type', 'preparation_arrivee')
            ->firstOrFail();
        $this->get(route('housekeeping.index'))
            ->assertOk()
            ->assertSee('Attendu le')
            ->assertDontSee('Marquer propre');
        $this->post(route('housekeeping.complete', $preparationTask))->assertForbidden();

        $this->post(route('reservations.transition', [$reservation, 'check-in']), [
            'check_in_time' => now()->format('H:i'),
        ])->assertSessionHasErrors('reservation');
        $this->prepareArrival($reservation);
        $this->post(route('reservations.transition', [$reservation, 'check-in']))
            ->assertSessionHasErrors('check_in_time');
        $this->post(route('reservations.transition', [$reservation, 'check-in']), [
            'check_in_time' => now('Africa/Dakar')->format('H:i'),
        ])
            ->assertRedirect();
        $arrivalSheet = $reservation->documents()->where('type', 'fiche_arrivee')->firstOrFail();
        $this->get(route('documents.show', $arrivalSheet))
            ->assertOk()
            ->assertSee('Imprimer la fiche d’arrivée')
            ->assertSee('Fiche d’arrivée');
        $this->assertDatabaseHas('hotel_documents', [
            'reservation_id' => $reservation->id,
            'type' => 'fiche_arrivee',
        ]);
        $this->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee('Imprimer la réservation')
            ->assertDontSee('Enregistrer le paiement')
            ->assertDontSee('>Paiements</a>', false)
            ->assertSee('Créer un devis')
            ->assertDontSee('Documents associés');

        $this->post(route('reservations.transition', [$reservation, 'check-out']), [
            'confirm_unpaid_balance' => '1',
        ])
            ->assertRedirect();
        $this->assertSame('a_nettoyer', $this->room->fresh()->state);
        $task = HousekeepingTask::where('reservation_id', $reservation->id)
            ->where('task_type', 'remise_en_etat')->firstOrFail();
        $this->actingAs($this->housekeeper)
            ->post(route('housekeeping.complete', $task))
            ->assertRedirect();

        $this->assertSame('libre', $this->room->fresh()->state);
        $this->assertSame('propre', $task->fresh()->status);
    }

    public function test_checkin_reprices_by_actual_time_and_creates_consented_light_cleaning_tasks(): void
    {
        $this->travelTo(now()->setTime(16, 0));
        DB::table('hotel_settings')->where('key', 'early_checkin_fee')->update(['value' => '5000']);
        $departure = today()->addDays(3);

        $this->post(route('reservations.store'), array_merge(
            $this->reservationData(today(), $departure),
            ['arrival_time' => '11:00']
        ))->assertRedirect(route('reservations.index'));

        $reservation = Reservation::firstOrFail();
        $this->assertSame('5000.00', $reservation->early_checkin_fee);
        $this->assertSame('95000.00', $reservation->total_amount);
        $this->prepareArrival($reservation);

        $this->post(route('reservations.transition', [$reservation, 'check-in']), [
            'check_in_time' => '17:00',
        ])->assertSessionHasErrors('check_in_time');
        $this->assertSame('attendue', $reservation->fresh()->status);

        $checkInResponse = $this->post(route('reservations.transition', [$reservation, 'check-in']), [
            'check_in_time' => '15:00',
            'light_housekeeping_consent' => '1',
        ]);
        $checkInResponse->assertRedirect(route('documents.show', $reservation->documents()->where('type', 'fiche_arrivee')->firstOrFail()));

        $reservation->refresh();
        $this->assertSame('0.00', $reservation->early_checkin_fee);
        $this->assertSame('90000.00', $reservation->total_amount);
        $this->assertSame('15:00', $reservation->checked_in_at->format('H:i'));
        $this->assertTrue($reservation->light_housekeeping_consent);
        $this->assertSame(2, HousekeepingTask::where('reservation_id', $reservation->id)
            ->where('task_type', 'entretien_leger')->count());
        $this->assertDatabaseHas('housekeeping_tasks', [
            'reservation_id' => $reservation->id,
            'task_type' => 'preparation_arrivee',
            'status' => 'propre',
        ]);
        $this->assertTrue(HousekeepingTask::where('reservation_id', $reservation->id)
            ->whereDate('task_date', today()->addDay())->where('task_type', 'entretien_leger')
            ->where('status', 'a_faire')->exists());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.check_in',
            'entity_id' => $reservation->id,
        ]);

        $task = HousekeepingTask::where('task_type', 'entretien_leger')->firstOrFail();
        $this->actingAs($this->housekeeper)
            ->get(route('housekeeping.index', ['date' => $task->task_date->toDateString()]))
            ->assertOk()
            ->assertSee('Entretien léger')
            ->assertSee('Accord du client confirmé');
        $this->post(route('housekeeping.complete', $task))->assertRedirect();
        $this->assertSame('occupee', $this->room->fresh()->state);

        $this->actingAs($this->receptionist);
        $this->post(route('reservations.transition', [$reservation, 'check-out']), [
            'confirm_unpaid_balance' => '1',
        ])->assertRedirect();
        $this->assertSame('a_nettoyer', $this->room->fresh()->state);
        $this->assertDatabaseHas('housekeeping_tasks', [
            'id' => $task->id,
            'status' => 'propre',
        ]);
        $this->assertSame('annulee', HousekeepingTask::where('task_type', 'entretien_leger')
            ->where('status', 'annulee')->firstOrFail()->status);
    }

    public function test_checkin_converts_browser_local_time_to_dakar_for_hotel_rules(): void
    {
        $hotelTime = now('Africa/Dakar')->startOfDay()->setTime(16, 0);
        $this->travelTo($hotelTime);
        DB::table('hotel_settings')->where('key', 'early_checkin_fee')->update(['value' => '5000']);

        $this->post(route('reservations.store'), $this->reservationData(today(), today()->addDay()))
            ->assertRedirect(route('reservations.index'));
        $reservation = Reservation::firstOrFail();
        $this->prepareArrival($reservation);

        $this->post(route('reservations.transition', [$reservation, 'check-in']), [
            'check_in_time' => $hotelTime->copy()->setTimezone('America/New_York')->format('H:i'),
            'client_timezone' => 'America/New_York',
        ])->assertRedirect();

        $reservation->refresh();
        $this->assertSame('16:00', $reservation->checked_in_at->format('H:i'));
        $this->assertSame('0.00', $reservation->early_checkin_fee);
    }

    public function test_payment_datetime_is_converted_from_browser_timezone(): void
    {
        $hotelTime = now('Africa/Dakar')->startOfDay()->setTime(15, 35);
        $this->travelTo($hotelTime);
        $this->post(route('reservations.store'), $this->reservationData(today(), today()->addDay()))
            ->assertRedirect(route('reservations.index'));
        $reservation = Reservation::firstOrFail();

        $this->post(route('payments.store'), [
            'reservation_id' => $reservation->id,
            'amount' => 1000,
            'currency' => 'XOF',
            'method' => 'carte',
            'paid_at' => $hotelTime->copy()->setTimezone('America/New_York')->format('Y-m-d\TH:i'),
            'client_timezone' => 'America/New_York',
        ])->assertRedirect(route('payments.index'));

        $this->assertSame('15:35', $reservation->payments()->firstOrFail()->paid_at->format('H:i'));
    }

    public function test_checkout_requires_unpaid_balance_confirmation_and_generates_invoice(): void
    {
        $this->post(route('reservations.store'), $this->reservationData(today(), today()->addDays(2)));
        $reservation = Reservation::firstOrFail();
        $this->prepareArrival($reservation);
        $this->post(route('reservations.transition', [$reservation, 'check-in']), [
            'check_in_time' => now()->format('H:i'),
        ])->assertRedirect();

        $this->from(route('reservations.index'))
            ->post(route('reservations.transition', [$reservation, 'check-out']))
            ->assertSessionHasErrors('confirm_unpaid_balance');
        $this->assertSame('en_cours', $reservation->fresh()->status);
        $this->assertDatabaseCount('hotel_documents', 1);
        $this->assertDatabaseHas('housekeeping_tasks', [
            'reservation_id' => $reservation->id,
            'task_type' => 'preparation_arrivee',
            'status' => 'propre',
        ]);

        $this->post(route('reservations.transition', [$reservation, 'check-out']), [
            'confirm_unpaid_balance' => '1',
        ])->assertRedirect();

        $this->assertSame('terminee', $reservation->fresh()->status);
        $this->assertSame('a_nettoyer', $this->room->fresh()->state);
        $this->assertDatabaseHas('hotel_documents', [
            'reservation_id' => $reservation->id,
            'type' => 'facture',
        ]);
        $this->assertDatabaseHas('housekeeping_tasks', [
            'reservation_id' => $reservation->id,
            'task_type' => 'remise_en_etat',
            'priority' => 'haute',
            'status' => 'a_faire',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.check_out',
            'entity_id' => $reservation->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'document.created',
            'entity' => 'hotel_document',
        ]);
    }

    public function test_paid_checkout_generates_one_invoice_without_balance_override(): void
    {
        $this->post(route('reservations.store'), $this->reservationData(today(), today()->addDay()));
        $reservation = Reservation::firstOrFail();
        $this->prepareArrival($reservation);
        $this->post(route('reservations.transition', [$reservation, 'check-in']), [
            'check_in_time' => now()->format('H:i'),
        ])->assertRedirect();

        $this->post(route('documents.create', [$reservation, 'facture']))->assertStatus(409);

        $this->post(route('payments.store'), [
            'reservation_id' => $reservation->id,
            'amount' => 30000,
            'currency' => 'XOF',
            'method' => 'carte',
            'paid_at' => now()->format('Y-m-d H:i:s'),
            'is_deposit' => '1',
        ])->assertRedirect(route('payments.index'));

        $response = $this->post(route('reservations.transition', [$reservation, 'check-out']));
        $invoice = $reservation->documents()->where('type', 'facture')->firstOrFail();
        $response->assertRedirect(route('documents.show', $invoice));
        $this->assertDatabaseCount('hotel_documents', 2);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'payment.recorded',
            'entity' => 'payment',
        ]);
    }

    public function test_similar_client_requires_history_review_before_creation(): void
    {
        $data = [
            'first_name' => 'Awa',
            'last_name' => 'Diop',
            'phone' => '770000000',
        ];

        $this->from(route('clients.index'))
            ->post(route('clients.store'), $data)
            ->assertRedirect(route('clients.index'))
            ->assertSessionHas('duplicateClients');
        $this->assertDatabaseCount('clients', 1);
        $this->get(route('clients.index'))
            ->assertOk()
            ->assertSee('Vérifiez les fiches similaires')
            ->assertSee('Awa Diop');

        $this->post(route('clients.store'), $data + ['confirm_duplicate' => '1'])
            ->assertRedirect(route('clients.index'))
            ->assertSessionHas('warning', 'Fiche créée après confirmation du doublon.');
        $this->assertDatabaseCount('clients', 2);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'client.created',
            'entity' => 'client',
        ]);
    }

    public function test_payment_currency_conversion_and_balance_limit_are_enforced(): void
    {
        $arrival = today()->addDays(4);
        $this->post(route('reservations.store'), $this->reservationData($arrival, $arrival->copy()->addDays(2)));
        $reservation = Reservation::firstOrFail();
        $payment = [
            'reservation_id' => $reservation->id,
            'currency' => 'EUR',
            'method' => 'virement',
            'paid_at' => now()->format('Y-m-d H:i:s'),
            'is_deposit' => '1',
        ];

        $this->from(route('payments.index'))
            ->post(route('payments.store'), $payment + ['amount' => 100])
            ->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payments', 0);

        $this->post(route('payments.store'), $payment + ['amount' => 50])
            ->assertRedirect(route('payments.index'));
        $this->assertDatabaseHas('payments', [
            'reservation_id' => $reservation->id,
            'currency' => 'EUR',
            'amount_xof' => 32797.85,
        ]);
    }

    public function test_wave_checkout_link_uses_the_current_balance_and_can_be_copied_from_the_reservation(): void
    {
        config([
            'app.url' => 'https://hotel.example',
            'services.wave.api_key' => 'test-wave-key',
        ]);
        URL::forceRootUrl('https://hotel.example');
        Http::fake([
            'api.wave.com/v1/checkout/sessions' => Http::response([
                'id' => 'cos-test-101',
                'wave_launch_url' => 'https://pay.wave.com/c/cos-test-101',
                'when_expires' => now()->addMinutes(30)->toIso8601String(),
            ], 201),
        ]);

        $this->post(route('reservations.store'), $this->reservationData(today()->addDays(3), today()->addDays(5)));
        $reservation = Reservation::firstOrFail();

        $this->post(route('online-payments.store', $reservation), ['provider' => 'wave'])
            ->assertRedirect(route('reservations.show', $reservation));

        $link = $reservation->onlinePaymentLinks()->firstOrFail();
        $this->assertSame('pending', $link->status);
        $this->assertSame('60000.00', $link->amount_xof);
        $this->assertDatabaseHas('online_payment_links', [
            'reservation_id' => $reservation->id,
            'provider' => 'wave',
            'status' => 'pending',
        ]);
        $this->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee('Orange Money sera activé')
            ->assertSee('https://pay.wave.com/c/cos-test-101')
            ->assertSee('Copier le lien');

        $waveRequest = Http::recorded()->first()[0];
        $this->assertSame('POST', $waveRequest->method());
        $this->assertSame('api.wave.com', parse_url($waveRequest->url(), PHP_URL_HOST));
        $this->assertSame('60000', $waveRequest['amount']);
        $this->assertSame('XOF', $waveRequest['currency']);
        $this->assertSame($link->order_id, $waveRequest['client_reference']);
        $this->assertStringStartsWith('https://hotel.example/', $waveRequest['success_url']);

        $this->post(route('online-payments.store', $reservation), ['provider' => 'wave'])
            ->assertRedirect(route('reservations.show', $reservation));
        $this->assertDatabaseCount('online_payment_links', 1);
        Http::assertSentCount(1);
    }

    public function test_wave_does_not_create_a_second_link_while_one_is_being_created(): void
    {
        config([
            'app.url' => 'https://hotel.example',
            'services.wave.api_key' => 'test-wave-key',
        ]);
        URL::forceRootUrl('https://hotel.example');
        Http::fake();
        $this->post(route('reservations.store'), $this->reservationData(today()->addDays(3), today()->addDays(5)));
        $reservation = Reservation::firstOrFail();
        OnlinePaymentLink::query()->create([
            'reservation_id' => $reservation->id,
            'created_by' => $this->receptionist->id,
            'provider' => 'wave',
            'order_id' => str_repeat('a', 40),
            'amount_xof' => 60000,
            'currency' => 'XOF',
            'status' => 'creating',
        ]);

        $this->from(route('reservations.show', $reservation))
            ->post(route('online-payments.store', $reservation), ['provider' => 'wave'])
            ->assertSessionHasErrors('provider');

        $this->assertDatabaseCount('online_payment_links', 1);
        Http::assertNothingSent();
    }

    public function test_wave_payment_setup_is_explained_without_showing_an_unusable_create_button(): void
    {
        config([
            'app.url' => 'http://localhost',
            'services.wave.api_key' => null,
        ]);
        $this->post(route('reservations.store'), $this->reservationData(today()->addDays(3), today()->addDays(5)));
        $reservation = Reservation::firstOrFail();

        $this->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee('Paiement Wave indisponible')
            ->assertSee('Ajoutez WAVE_API_KEY')
            ->assertSee('APP_URL')
            ->assertDontSee('Créer / récupérer le lien Wave');
    }

    public function test_wave_return_records_only_a_provider_verified_payment_and_is_idempotent(): void
    {
        config([
            'app.url' => 'https://hotel.example',
            'services.wave.api_key' => 'test-wave-key',
        ]);
        URL::forceRootUrl('https://hotel.example');
        Http::fake([
            'api.wave.com/v1/checkout/sessions' => Http::response([
                'id' => 'cos-test-102',
                'wave_launch_url' => 'https://pay.wave.com/c/cos-test-102',
                'when_expires' => now()->addMinutes(30)->toIso8601String(),
            ], 201),
        ]);

        $this->post(route('reservations.store'), $this->reservationData(today()->addDays(3), today()->addDays(5)));
        $reservation = Reservation::firstOrFail();
        $this->post(route('online-payments.store', $reservation), ['provider' => 'wave'])
            ->assertRedirect(route('reservations.show', $reservation));
        $link = $reservation->onlinePaymentLinks()->firstOrFail();

        Http::fake([
            'api.wave.com/v1/checkout/sessions/cos-test-102' => Http::response([
                'id' => 'cos-test-102',
                'client_reference' => $link->order_id,
                'amount' => '60000',
                'currency' => 'XOF',
                'checkout_status' => 'complete',
                'payment_status' => 'succeeded',
                'transaction_id' => 'WAVE-TRANSACTION-102',
                'when_completed' => now()->toIso8601String(),
            ], 200),
        ]);

        $this->get(route('online-payments.result', ['orderId' => $link->order_id]))
            ->assertOk()
            ->assertSee('Paiement confirmé');
        $this->get(route('online-payments.result', ['orderId' => $link->order_id]))
            ->assertOk()
            ->assertSee('Paiement confirmé');

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'reservation_id' => $reservation->id,
            'recorded_by' => $this->receptionist->id,
            'currency' => 'XOF',
            'amount_xof' => 60000,
            'method' => 'wave',
            'reference' => 'WAVE-TRANSACTION-102',
        ]);
        $this->assertSame('paid', $link->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'payment.online_received',
            'entity' => 'payment',
        ]);
        $this->get(route('payments.index'))
            ->assertOk()
            ->assertSee('Paiement en ligne');
    }

    public function test_wave_return_does_not_record_a_payment_when_provider_amount_does_not_match(): void
    {
        config([
            'app.url' => 'https://hotel.example',
            'services.wave.api_key' => 'test-wave-key',
        ]);
        URL::forceRootUrl('https://hotel.example');
        Http::fake([
            'api.wave.com/v1/checkout/sessions' => Http::response([
                'id' => 'cos-test-103',
                'wave_launch_url' => 'https://pay.wave.com/c/cos-test-103',
            ], 201),
        ]);

        $this->post(route('reservations.store'), $this->reservationData(today()->addDays(3), today()->addDays(5)));
        $reservation = Reservation::firstOrFail();
        $this->post(route('online-payments.store', $reservation), ['provider' => 'wave']);
        $link = $reservation->onlinePaymentLinks()->firstOrFail();

        Http::fake([
            'api.wave.com/v1/checkout/sessions/cos-test-103' => Http::response([
                'id' => 'cos-test-103',
                'client_reference' => $link->order_id,
                'amount' => '1',
                'currency' => 'XOF',
                'checkout_status' => 'complete',
                'payment_status' => 'succeeded',
                'transaction_id' => 'WAVE-TRANSACTION-103',
            ], 200),
        ]);

        $this->get(route('online-payments.result', ['orderId' => $link->order_id]))
            ->assertOk()
            ->assertSee('Aucun paiement n’a été enregistré');

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('pending', $link->fresh()->status);
    }

    public function test_wave_expires_an_old_amount_link_before_issuing_a_replacement(): void
    {
        config([
            'app.url' => 'https://hotel.example',
            'services.wave.api_key' => 'test-wave-key',
        ]);
        URL::forceRootUrl('https://hotel.example');
        Http::fake([
            'api.wave.com/*' => Http::sequence()
                ->push([
                    'id' => 'cos-test-104',
                    'wave_launch_url' => 'https://pay.wave.com/c/cos-test-104',
                ], 201)
                ->push([], 200)
                ->push([
                    'id' => 'cos-test-105',
                    'wave_launch_url' => 'https://pay.wave.com/c/cos-test-105',
                ], 201),
        ]);

        $this->post(route('reservations.store'), $this->reservationData(today()->addDays(3), today()->addDays(5)));
        $reservation = Reservation::firstOrFail();
        $this->post(route('online-payments.store', $reservation), ['provider' => 'wave']);
        $oldLink = $reservation->onlinePaymentLinks()->firstOrFail();

        $this->post(route('payments.store'), [
            'reservation_id' => $reservation->id,
            'amount' => 10000,
            'currency' => 'XOF',
            'method' => 'carte',
            'paid_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect(route('payments.index'));

        $this->post(route('online-payments.store', $reservation), ['provider' => 'wave'])
            ->assertRedirect(route('reservations.show', $reservation));

        $this->assertSame('expired', $oldLink->fresh()->status);
        $this->assertDatabaseHas('online_payment_links', [
            'reservation_id' => $reservation->id,
            'provider_session_id' => 'cos-test-105',
            'amount_xof' => 50000,
            'status' => 'pending',
        ]);
        Http::assertSentCount(3);
    }

    public function test_reception_role_cannot_administer_user_accounts(): void
    {
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_direction_can_reset_a_collaborator_password(): void
    {
        $direction = User::where('email', 'direction@hotel.local')->firstOrFail();
        $this->actingAs($direction)
            ->from(route('users.index'))
            ->put(route('users.password', $this->receptionist), [
                'password' => 'Court12',
                'password_confirmation' => 'Court12',
            ])
            ->assertSessionHasErrors('password');

        $this->actingAs($direction)
            ->put(route('users.password', $this->receptionist), [
                'password' => 'MotPass8',
                'password_confirmation' => 'MotPass8',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('MotPass8', $this->receptionist->fresh()->password));
    }

    public function test_direction_dashboard_quick_links_open_read_only_pages(): void
    {
        $arrival = today()->addDays(3);
        $this->post(route('reservations.store'), $this->reservationData($arrival, $arrival->copy()->addDay()));
        $archivedClient = Client::create(['first_name' => 'Archive', 'last_name' => 'Client']);
        Reservation::create([
            'reference' => 'HISTORIQUE-TEST',
            'client_id' => $archivedClient->id,
            'room_id' => $this->room->id,
            'created_by' => $this->receptionist->id,
            'channel' => 'telephone',
            'arrival_date' => today()->subDays(30),
            'departure_date' => today()->subDays(29),
            'status' => 'terminee',
            'nightly_rate' => 30000,
            'early_checkin_fee' => 0,
            'total_amount' => 30000,
            'currency' => 'XOF',
        ]);
        HousekeepingTask::create([
            'room_id' => $this->room->id,
            'task_date' => today(),
            'priority' => 'haute',
            'status' => 'a_faire',
        ]);

        $direction = User::where('email', 'direction@hotel.local')->firstOrFail();
        $this->actingAs($direction)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Voir le planning')
            ->assertSee('Tout voir')
            ->assertSee('Ouvrir')
            ->assertSee(route('reservations.index', ['all' => 1]), false);

        $this->get(route('reservations.index', [
            'from' => $arrival->toDateString(),
            'to' => $arrival->copy()->addDay()->toDateString(),
        ]))
            ->assertOk()
            ->assertSee('Awa Diop')
            ->assertSee('Ouvrir')
            ->assertDontSee('Imprimer')
            ->assertDontSee('Nouvelle réservation')
            ->assertDontSee('Check-in');

        $this->get(route('reservations.index', ['all' => 1]))
            ->assertOk()
            ->assertSee('Tous les séjours')
            ->assertSee('Archive Client');

        $this->get(route('housekeeping.index'))
            ->assertOk()
            ->assertSee('Liste de ménage')
            ->assertDontSee('Marquer propre');

        $this->post(route('reservations.store'), $this->reservationData($arrival, $arrival->copy()->addDay()))
            ->assertForbidden();
    }

    public function test_direction_can_create_a_collaborator_with_an_eight_character_password(): void
    {
        $direction = User::where('email', 'direction@hotel.local')->firstOrFail();
        $data = [
            'name' => 'Compte Test',
            'email' => 'nouveau@test.local',
            'role_id' => Role::where('code', 'reception')->value('id'),
            'password' => 'Abc12345',
            'password_confirmation' => 'Abc12345',
        ];

        $this->actingAs($direction)
            ->from(route('users.index'))
            ->post(route('users.store'), array_merge($data, [
                'password' => 'Abc1234',
                'password_confirmation' => 'Abc1234',
            ]))
            ->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);

        $this->post(route('users.store'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check($data['password'], User::where('email', $data['email'])->firstOrFail()->password));
    }

    public function test_demo_login_and_account_deactivation_are_enforced(): void
    {
        auth()->logout();
        $this->post(route('login.store'), [
            'email' => 'direction@hotel.local',
            'password' => 'Hotel2026!',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->get(route('dashboard', ['period' => 'month']))->assertOk();

        auth()->logout();
        User::where('email', 'direction@hotel.local')->update(['is_active' => false]);
        $this->post(route('login.store'), [
            'email' => 'direction@hotel.local',
            'password' => 'Hotel2026!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_role_pages_and_printable_documents_render(): void
    {
        $direction = User::where('email', 'direction@hotel.local')->firstOrFail();
        $this->actingAs($direction)
            ->get(route('dashboard'))->assertOk()
            ->assertSee('Tableau de bord')
            ->assertSee('dashboard-hero', false)
            ->assertSee('dashboard-metrics', false);
        $this->get(route('rooms.index'))->assertOk();
        $this->get(route('settings.index'))->assertOk();
        $this->get(route('users.index'))->assertOk();

        $this->actingAs($this->receptionist);
        $this->get(route('housekeeping.index'))->assertOk()->assertSee('Liste de ménage');
        $this->get(route('rooms.index'))
            ->assertOk()
            ->assertSee('État des chambres')
            ->assertDontSee('Ajouter une chambre');
        $this->get(route('reservations.index'))->assertOk();
        $this->get(route('clients.index'))->assertOk();
        $this->get(route('clients.show', $this->client))->assertOk();
        $this->get(route('payments.index'))->assertOk();
        $this->get(route('notes.index'))->assertOk();
        $this->get(route('profile.show'))->assertOk();

        $arrival = today()->addDays(3);
        $this->post(route('reservations.store'), $this->reservationData($arrival, $arrival->copy()->addDay()));
        $reservation = Reservation::firstOrFail();
        $this->get(route('reservations.index', [
            'from' => $arrival->toDateString(),
            'to' => $arrival->copy()->addDay()->toDateString(),
        ]))->assertOk()
            ->assertSee('Ouvrir')
            ->assertDontSee('Imprimer')
            ->assertDontSee('>Paiement</a>', false)
            ->assertDontSee('Modifier')
            ->assertSee('Devis')
            ->assertDontSee('Confirmation</button>');
        $this->post(route('documents.create', [$reservation, 'confirmation']))
            ->assertRedirect();
        $this->get(route('documents.show', $reservation->documents()->firstOrFail()))
            ->assertOk()->assertSee('Confirmation de réservation');

        $this->actingAs($this->housekeeper)->get(route('housekeeping.index'))->assertOk();
    }

    private function prepareArrival(Reservation $reservation): void
    {
        $task = $reservation->housekeepingTasks()
            ->where('task_type', 'preparation_arrivee')
            ->firstOrFail();

        $this->actingAs($this->housekeeper)
            ->get(route('housekeeping.index'))
            ->assertOk()
            ->assertSee('Liste de ménage')
            ->assertSee('Attendu le')
            ->assertSee('Prête avant 14 h')
            ->assertSee('À attribuer')
            ->assertSee('Marquer propre');

        $this->post(route('housekeeping.complete', $task))
            ->assertRedirect();

        $this->assertSame('reservee', $this->room->fresh()->state);
        $this->actingAs($this->receptionist);
    }

    private function reservationData(\Illuminate\Support\Carbon $arrival, \Illuminate\Support\Carbon $departure): array
    {
        return [
            'client_id' => $this->client->id,
            'room_id' => $this->room->id,
            'channel' => 'telephone',
            'arrival_date' => $arrival->toDateString(),
            'departure_date' => $departure->toDateString(),
        ];
    }
}
