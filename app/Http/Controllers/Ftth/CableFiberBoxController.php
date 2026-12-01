<?php

namespace App\Http\Controllers\Ftth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\FtthCableFiberBox;
use App\Models\FtthFiberCable;

class CableFiberBoxController extends Controller
{

    public function store(Request $request)
    {
        $request->validate([
            'info' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:20'],
            'number_fiber' => ['required', 'integer', 'min:1'],
            'input_fiber_box_id' => ['required', 'exists:ftth_fiber_boxes,id'],
            'output_fiber_box_id' => ['nullable', 'exists:ftth_fiber_boxes,id'],
            'current_box_id' => ['nullable', 'integer'],
            'identification' => ['nullable', 'string', 'max:255'],
        ]);

        $currentBoxId = (int) ($request->current_box_id ?? $request->input_fiber_box_id);
        $isOutputBox = $request->output_fiber_box_id && (int) $request->output_fiber_box_id === $currentBoxId;

        FtthCableFiberBox::create([
            'info' => $request->info,
            'color' => $request->color ? strtoupper($request->color) : null,
            'number_fiber' => $request->number_fiber,
            'input_fiber_box_id' => $request->input_fiber_box_id,
            'output_fiber_box_id' => $request->output_fiber_box_id,
            'identification_input' => $isOutputBox ? null : $request->identification,
            'identification_output' => $isOutputBox ? $request->identification : null,
        ]);

        return redirect()->back()->with('success', 'Cabo cadastrado com sucesso!');
    }

    public function destroy($id)
    {
        $cable = FtthCableFiberBox::findOrFail($id);

        $hasFibers = FtthFiberCable::where('cable_fiber_box_id', $id)->exists();

        if ($hasFibers) {
            return redirect()->back()
                ->with('error', 'Cabo possui fibras cadastradas');
        }

        $cable->delete();

        return redirect()->back()
            ->with('success', 'Cabo removido');
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'info' => [
                'required',
                'string',
                'max:255',
            ],
            'color' => [
                'required',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],
            'identification' => [
                'nullable',
                'string',
                'max:255',
            ],
            'current_box_id' => [
                'nullable',
                'integer',
            ],
        ]);

        $cable = FtthCableFiberBox::findOrFail($id);
        $currentBoxId = (int) ($data['current_box_id'] ?? $cable->input_fiber_box_id);
        $isOutputBox = $cable->output_fiber_box_id && (int) $cable->output_fiber_box_id === $currentBoxId;

        $updatePayload = [
            'info' => $data['info'],
            'color' => strtoupper($data['color']),
        ];

        if ($isOutputBox) {
            $updatePayload['identification_output'] = $data['identification'] ?? null;
        } else {
            $updatePayload['identification_input'] = $data['identification'] ?? null;
        }

        $cable->update($updatePayload);

        return back()->with(
            'success',
            'Cabo atualizado com sucesso!'
        );
    }
}
