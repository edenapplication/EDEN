<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agence;
use Illuminate\Http\Request;

class AgenceController extends Controller
{
    public function index(Request $request)
    {
        $agences = Agence::withCount('users')
            ->when($request->filled('q'), function ($q) use ($request) {
                $q->where(function ($sub) use ($request) {
                    $sub->where('nom', 'like', '%' . $request->q . '%')
                        ->orWhere('code', 'like', '%' . $request->q . '%')
                        ->orWhere('ville', 'like', '%' . $request->q . '%');
                });
            })
            ->orderBy('nom')
            ->get();

        return view('admin.agences.index', compact('agences'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nom'       => 'required|string|max:100|unique:agences,nom',
            'code'      => 'required|string|max:20|unique:agences,code',
            'ville'     => 'nullable|string|max:100',
            'telephone' => 'nullable|string|max:30',
            'actif'     => 'nullable|boolean',
        ]);

        Agence::create([
            'nom'       => $request->nom,
            'code'      => strtoupper($request->code),
            'ville'     => $request->ville,
            'telephone' => $request->telephone,
            'actif'     => $request->boolean('actif', true),
        ]);

        return back()->with('success', 'Agence créée : ' . strtoupper($request->code));
    }

    public function update(Request $request, $id)
    {
        $agence = Agence::findOrFail($id);

        $request->validate([
            'nom'       => 'required|string|max:100|unique:agences,nom,' . $id,
            'code'      => 'required|string|max:20|unique:agences,code,' . $id,
            'ville'     => 'nullable|string|max:100',
            'telephone' => 'nullable|string|max:30',
            'actif'     => 'nullable|boolean',
        ]);

        $agence->update([
            'nom'       => $request->nom,
            'code'      => strtoupper($request->code),
            'ville'     => $request->ville,
            'telephone' => $request->telephone,
            'actif'     => $request->boolean('actif', true),
        ]);

        return back()->with('success', 'Agence mise à jour');
    }

    public function destroy($id)
    {
        $agence = Agence::findOrFail($id);

        if ($agence->users()->count() > 0) {
            return back()->with('error', 'Impossible : des utilisateurs sont rattachés à cette agence.');
        }

        $agence->delete();
        return back()->with('success', 'Agence supprimée');
    }

    public function toggleActif($id)
    {
        $agence = Agence::findOrFail($id);
        $agence->update(['actif' => !$agence->actif]);
        return back()->with('success', $agence->actif ? 'Agence activée' : 'Agence désactivée');
    }
}