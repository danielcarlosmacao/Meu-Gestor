<?php

namespace App\Http\Controllers\Ftth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\FtthPon;

class PonController extends Controller
{

    public function index()
    {
        $pons = FtthPon::orderBy('olt')
            ->orderBy('info')
            ->get();

        return view('ftth.pons', compact('pons'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'olt' => ['required', 'string', 'max:255'],
            'info' => ['required', 'string', 'max:255'],
            'signal' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:20', 'regex:/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/'],
            'coordinates' => ['required', 'string', 'max:255'],
        ], [
            'color.regex' => 'A cor deve estar no formato hexadecimal, ex.: #2563eb.',
        ]);

        FtthPon::create([
            'olt' => $validated['olt'],
            'info' => $validated['info'],
            'signal' => $validated['signal'] ?? null,
            'color' => $validated['color'] ?? null,
            'coordinates' => $validated['coordinates'],
        ]);

        return redirect()->back()->with('success', 'PON criada com sucesso.');
    }

    public function update(Request $request, $id)
    {
        $pon = FtthPon::findOrFail($id);

        $validated = $request->validate([
            'olt' => ['required', 'string', 'max:255'],
            'info' => ['required', 'string', 'max:255'],
            'signal' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:20', 'regex:/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/'],
            'coordinates' => ['required', 'string', 'max:255'],
        ], [
            'color.regex' => 'A cor deve estar no formato hexadecimal, ex.: #2563eb.',
        ]);

        $pon->update([
            'olt' => $validated['olt'],
            'info' => $validated['info'],
            'signal' => $validated['signal'] ?? null,
            'color' => $validated['color'] ?? null,
            'coordinates' => $validated['coordinates'],
        ]);

        return redirect()->back()->with('success', 'PON atualizada com sucesso.');
    }

    public function destroy($id)
    {
        $pon = FtthPon::findOrFail($id);
        $pon->delete();

        return redirect()->back()->with('success', 'PON excluída com sucesso.');
    }
}
