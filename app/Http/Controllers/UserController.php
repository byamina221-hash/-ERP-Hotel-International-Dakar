<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', [
            'users' => User::with('role')->orderBy('name')->paginate(20),
            'roles' => Role::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role_id' => ['required', 'exists:roles,id'],
        ]);
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role_id' => $data['role_id'],
            'is_active' => true,
        ]);
        $audit->record('user.created', 'user', $user->id, ['role_id' => $user->role_id]);

        return back()->with('success', 'Compte créé. Communiquez son mot de passe initial au collaborateur de façon sécurisée.');
    }

    public function toggle(User $user, AuditService $audit): RedirectResponse
    {
        abort_if($user->is(auth()->user()), 422, 'Vous ne pouvez pas désactiver votre propre compte.');

        $user->update(['is_active' => ! $user->is_active]);
        $audit->record('user.status_changed', 'user', $user->id, ['is_active' => $user->is_active]);

        return back()->with('success', $user->is_active ? 'Compte réactivé.' : 'Compte désactivé.');
    }

    public function resetPassword(Request $request, User $user, AuditService $audit): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $user->update(['password' => Hash::make($data['password'])]);
        $audit->record('user.password_reset', 'user', $user->id);

        return back()->with('success', 'Mot de passe réinitialisé. Transmettez-le au collaborateur de façon sécurisée.');
    }
}
