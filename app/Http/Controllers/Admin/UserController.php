<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $agences = Agence::orderBy('nom')->get();

        $users = User::with('agence')
            ->when($request->filled('agence_id'), fn($q) => $q->where('agence_id', $request->agence_id))
            ->when($request->filled('role'),      fn($q) => $q->where('role', $request->role))
            ->orderBy('name')
            ->get();

        return view('admin.users.index', compact('users', 'agences'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'                 => 'required|string|max:100',
            'email'                => 'required|email|unique:users,email',
            'reference'            => 'required|string|unique:users,reference|max:50',
            'password'             => 'required|string|min:6',
            'role'                 => 'required|in:admin,rh,commercial,geometre,comptable',
            'agence_id'            => 'nullable|required_if:role,rh,commercial,geometre,comptable|exists:agences,id',
            'acces_toutes_agences' => 'nullable|boolean',
        ]);

        $accesGlobal = $request->boolean('acces_toutes_agences') || $request->role === 'admin';

        User::create([
            'name'                 => $request->name,
            'email'                => $request->email,
            'reference'            => strtoupper($request->reference),
            'password'             => Hash::make($request->password),
            'role'                 => $request->role,
            'actif'                => true,
            'agence_id'            => $accesGlobal ? null : $request->agence_id,
            'acces_toutes_agences' => $accesGlobal,
        ]);

        return back()->with('success', 'Utilisateur créé avec la référence : ' . strtoupper($request->reference));
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name'                 => 'required|string|max:100',
            'email'                => 'required|email|unique:users,email,' . $id,
            'reference'            => 'required|string|unique:users,reference,' . $id . '|max:50',
            'password'             => 'nullable|string|min:6',
            'role'                 => 'required|in:admin,rh,commercial,geometre,comptable',
            'agence_id'            => 'nullable|required_if:role,rh,commercial,geometre,comptable|exists:agences,id',
            'acces_toutes_agences' => 'nullable|boolean',
        ]);

        $accesGlobal = $request->boolean('acces_toutes_agences') || $request->role === 'admin';

        $data = [
            'name'                 => $request->name,
            'email'                => $request->email,
            'reference'            => strtoupper($request->reference),
            'role'                 => $request->role,
            'agence_id'            => $accesGlobal ? null : $request->agence_id,
            'acces_toutes_agences' => $accesGlobal,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        return back()->with('success', 'Utilisateur mis à jour');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Vous ne pouvez pas supprimer votre propre compte.');
        }
        $user->delete();
        return back()->with('success', 'Utilisateur supprimé');
    }

    public function toggleActif($id)
    {
        $user = User::findOrFail($id);
        $user->update(['actif' => !$user->actif]);
        return back()->with('success', $user->actif ? 'Compte activé' : 'Compte désactivé');
    }
}