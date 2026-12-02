<?php

namespace App\Http\Controllers\VacationManager;

use App\Http\Controllers\Controller;
use App\Models\Vacation;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\Holiday;


class VacationCalendarController extends Controller
{
    public function index(Request $request)
    {
        $year = (int) $request->input('year', now()->year);

        // Busca todas as férias que caem em qualquer parte do ano
        $vacations = Vacation::with('Collaborator')
            ->whereYear('start_date', '<=', $year)
            ->whereYear('end_date', '>=', $year)
            ->get();

        $holidayRecords = Holiday::query()->get();
        $holidays = [];

        foreach ($holidayRecords as $holiday) {
            $rawDate = trim((string) ($holiday->date ?? ''));
            if ($rawDate === '') {
                continue;
            }

            $type = strtolower(trim((string) ($holiday->type ?? '')));
            $day = null;
            $month = null;
            $recordYear = null;

            // 1. Formato DD/MM ou DD-MM (ex: "20/11")
            if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})$/', $rawDate, $m)) {
                $day = (int) $m[1];
                $month = (int) $m[2];
            }
            // 2. Formato DD/MM/YYYY ou DD-MM-YYYY (ex: "03/12/2026")
            elseif (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $rawDate, $m)) {
                $day = (int) $m[1];
                $month = (int) $m[2];
                $recordYear = (int) $m[3];
            }
            // 3. Formato ISO YYYY-MM-DD ou Carbon/DateTime
            else {
                try {
                    $parsed = $holiday->date instanceof \DateTimeInterface
                        ? Carbon::instance($holiday->date)
                        : Carbon::parse($rawDate);

                    $day = (int) $parsed->day;
                    $month = (int) $parsed->month;
                    $recordYear = (int) $parsed->year;
                } catch (\Throwable $e) {
                    continue;
                }
            }

            if (!$month || !$day || !checkdate($month, $day, 2024)) {
                continue;
            }

            $targetDate = null;

            // Recorrente anual
            if (in_array($type, ['appellant', 'annual', 'yearly', 'recurring', 'recurrent'], true)) {
                if ($month === 2 && $day === 29 && !Carbon::createFromDate($year, 1, 1)->isLeapYear()) {
                    continue;
                }
                $targetDate = Carbon::createFromDate($year, $month, $day);
            }
            // Data única (se $recordYear bater com $year, ou se não houver ano salvo na string)
            elseif ($type === 'unique') {
                if ($recordYear === $year) {
                    if (checkdate($month, $day, $year)) {
                        $targetDate = Carbon::createFromDate($year, $month, $day);
                    }
                }
            }

            if ($targetDate && (int) $targetDate->year === $year) {
                $label = $holiday->name
                    ?? $holiday->title
                    ?? $holiday->description
                    ?? 'Feriado';

                $holidays[$targetDate->format('Y-m-d')] = $label;
            }
        }

        ksort($holidays);

        return view('vacation_manager.calendar.index', compact('vacations', 'year', 'holidays'));
    }


    public function interactive()
    {
        return view('vacation_manager.calendar.interactive');
    }

    /**
     * Retorna os eventos de férias em formato JSON.
     */
    public function events()
    {
        $vacations = Vacation::with('Collaborator')->whereNull('deleted_at')->get();

        $events = [];

        foreach ($vacations as $vacation) {
            if (!$vacation->collaborator) continue;

            $events[] = [
                'id'    => $vacation->id,
                'title' => $vacation->collaborator->name,
                'start' => $vacation->start_date->toDateString(),
                'end'   => Carbon::parse($vacation->end_date)->addDay()->toDateString(), // FullCalendar is exclusive on end
                'color' => $vacation->collaborator->color,
                'allDay' => true,
            ];
        }

        return response()->json($events);
    }

    /**
     * Atualiza uma férias via drag & drop.
     */
    public function updateEvent(Request $request)
    {
        $validated = $request->validate([
            'id'    => 'required|exists:vacations,id',
            'start' => 'required|date',
            'end'   => 'required|date',
        ]);

        $vacation = Vacation::findOrFail($validated['id']);
        $vacation->start_date = $validated['start'];
        $vacation->end_date = Carbon::parse($validated['end'])->subDay(); // Ajuste inverso
        $vacation->save();

        return response()->json(['success' => true]);
    }
}
