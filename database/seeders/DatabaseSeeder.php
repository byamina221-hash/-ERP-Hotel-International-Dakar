<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $roleDefinitions = [
            'reception' => 'Réceptionniste',
            'chef_reception' => 'Cheffe de réception',
            'etage' => 'Service d’étage',
            'direction' => 'Direction',
        ];

        foreach ($roleDefinitions as $code => $name) {
            Role::firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $permissionDefinitions = [
            'reservations.manage' => ['Gérer les réservations', 'reservations'],
            'clients.manage' => ['Gérer les clients', 'clients'],
            'payments.manage' => ['Gérer les paiements', 'paiements'],
            'housekeeping.manage' => ['Gérer le ménage', 'menage'],
            'notes.manage' => ['Gérer les notes d’équipe', 'notes'],
            'dashboard.view' => ['Consulter le tableau de bord', 'dashboard'],
            'users.manage' => ['Gérer les utilisateurs', 'utilisateurs'],
            'rooms.manage' => ['Gérer les chambres', 'chambres'],
        ];

        foreach ($permissionDefinitions as $code => [$name, $module]) {
            Permission::firstOrCreate(['code' => $code], ['name' => $name, 'module' => $module]);
        }

        $permissions = Permission::all()->keyBy('code');
        $rolePermissions = [
            'reception' => ['reservations.manage', 'clients.manage', 'payments.manage', 'notes.manage'],
            'chef_reception' => [
                'reservations.manage', 'clients.manage', 'payments.manage',
                'housekeeping.manage', 'notes.manage', 'dashboard.view', 'rooms.manage',
            ],
            'etage' => ['housekeeping.manage'],
            'direction' => ['dashboard.view', 'users.manage', 'rooms.manage'],
        ];

        foreach ($rolePermissions as $roleCode => $codes) {
            $role = Role::where('code', $roleCode)->firstOrFail();
            $role->permissions()->sync(collect($codes)->map(fn (string $code) => $permissions->get($code)->id));
        }

        DB::table('hotel_settings')->insertOrIgnore([
            [
                'key' => 'early_checkin_fee',
                'value' => '0',
                'description' => 'Supplément configurable pour une arrivée avant 14 h (XOF).',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'eur_exchange_rate',
                'value' => '655.957',
                'description' => 'Équivalence d’un euro en XOF utilisée pour le suivi des paiements.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'key' => 'checkin_standard_time',
                'value' => '14:00',
                'description' => 'Heure standard de mise à disposition de la chambre.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        if (User::query()->doesntExist()) {
            User::create([
                'name' => 'Direction Hôtel',
                'email' => 'direction@hotel.local',
                'password' => 'Hotel2026!',
                'role_id' => Role::where('code', 'direction')->value('id'),
                'is_active' => true,
            ]);
        }
    }
}
