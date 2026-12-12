<?php

namespace App\Http\Controllers\VacationManager;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HolidayController extends Controller
{
    public function index()
    {
        $holidays = Holiday::orderByRaw('MONTH(date) ASC, DAY(date) ASC')
            ->get();

        return view('vacation_manager.holidays.index', compact('holidays'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'type' => ['required', Rule::in(['unique', 'appellant'])],
            'visible' => ['required', Rule::in(['yes', 'no'])],
        ]);

        Holiday::create([
            'name' => $validated['name'],
            'date' => $validated['date'],
            'type' => $validated['type'],
            'visible' => $validated['visible'],
        ]);

        return redirect()
            ->route('vacation_manager.holidays.index')
            ->with('success', 'Feriado cadastrado com sucesso.');
    }

    public function update(Request $request, $id)
    {
        $holiday = Holiday::findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'type' => ['required', Rule::in(['unique', 'appellant'])],
            'visible' => ['required', Rule::in(['yes', 'no'])],
        ]);

        $holiday->update([
            'name' => $validated['name'],
            'date' => $validated['date'],
            'type' => $validated['type'],
            'visible' => $validated['visible'],
        ]);

        return redirect()
            ->route('vacation_manager.holidays.index')
            ->with('success', 'Feriado atualizado com sucesso.');
    }

    public function destroy($id)
    {
        $holiday = Holiday::findOrFail($id);
        $holiday->delete();

        return redirect()
            ->route('vacation_manager.holidays.index')
            ->with('success', 'Feriado excluído com sucesso.');
    }
}
