<?php

namespace App\Http\Controllers\VacationManager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\WorkSchedule;
use App\Models\Collaborator;
use App\Models\WorkScheduleVisibility;
use App\Models\Holiday;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use App\Services\SettingService;

class WorkSchedulesController extends Controller
{
    public function index($date = null)
    {
        if ($date && preg_match('/^(\d{1,2})-(\d{2})$/', $date, $matches)) {
            $monthInt = (int) $matches[1];
            $yearInt = (int) ('20' . $matches[2]);

            if ($monthInt >= 1 && $monthInt <= 12) {
                $canonicalDate = str_pad((string) $monthInt, 2, '0', STR_PAD_LEFT) . '-' . $matches[2];

                // Redireciona 1-27 para 01-27 para manter uma única URL canônica
                if ($date !== $canonicalDate) {
                    return redirect()->route('vacation_manager.work_schedules.index', [
                        'date' => $canonicalDate,
                    ]);
                }

                $month = str_pad((string) $monthInt, 2, '0', STR_PAD_LEFT);
                $year = (string) $yearInt;
            } else {
                $month = date('m');
                $year = date('Y');
            }
        } else {
            $month = date('m');
            $year = date('Y');
        }

        $currentMonthYear = $month . '-' . substr($year, -2);
        $visibilityValue = WorkScheduleVisibility::where('month_year', $currentMonthYear)->value('visible');
        $isScheduleVisible = $visibilityValue === 'yes';

        $startOfMonth = Carbon::createFromDate((int) $year, (int) $month, 1)->startOfMonth();
        $endOfMonth = Carbon::createFromDate((int) $year, (int) $month, 1)->endOfMonth();

        // Pega o domingo da primeira semana e o sábado da última semana para fechar a grade completa
        $startOfCalendar = $startOfMonth->copy()->subDays($startOfMonth->dayOfWeek); // Domingo
        $endOfCalendar = $endOfMonth->copy()->addDays(6 - $endOfMonth->dayOfWeek); // Sábado

        // Busca colaboradores ativos, com escalas 6x1 ou 5x2, ordenados por nome
        $colaboradores = Collaborator::query()
            ->where('status', 'active')
            ->whereIn('work_scale', ['6x1', '5x2'])
            ->orderBy('scale_group', 'asc')
            ->orderBy('name', 'asc')
            ->with(['workSchedules' => function ($query) use ($startOfCalendar, $endOfCalendar) {
                $query->whereBetween('date', [$startOfCalendar, $endOfCalendar]);
            }])
            ->get();

        // Cria o período contínuo de dias para preencher as colunas
        $period = CarbonPeriod::create($startOfCalendar, $endOfCalendar);
        $daysList = [];
        foreach ($period as $dt) {
            $daysList[] = $dt->copy();
        }

        // Organiza as jornadas em um array indexado por [colaborador_id][YYYY-MM-DD]
        $schedulesMap = [];
        foreach ($colaboradores as $colaborador) {
            foreach ($colaborador->workSchedules as $schedule) {
                $dateKey = $schedule->date->format('Y-m-d');
                $schedulesMap[$colaborador->id][$dateKey] = $schedule;
            }
        }

        $prevMonthStart = $startOfMonth->copy()->subMonth()->startOfMonth();
        $prevMonthEnd = $prevMonthStart->copy()->endOfMonth();

        $prevMonthSchedules = WorkSchedule::whereIn('collaborator_id', $colaboradores->pluck('id'))
            ->where('type', 'day_off')
            ->whereBetween('date', [$prevMonthStart->format('Y-m-d'), $prevMonthEnd->format('Y-m-d')])
            ->get();

        $prevMonthDayOffMap = [];
        foreach ($prevMonthSchedules as $prevSchedule) {
            $collabId = (int) $prevSchedule->collaborator_id;
            $dayNumber = (int) Carbon::parse($prevSchedule->date)->format('d');
            $prevMonthDayOffMap[$collabId][$dayNumber] = true;
        }

        return view('vacation_manager.work_schedules.index', compact(
            'colaboradores',
            'daysList',
            'schedulesMap',
            'month',
            'year',
            'startOfMonth',
            'isScheduleVisible',
            'prevMonthDayOffMap'
        ));
    }

    // Adicione este método para tratar o clique na célula
    public function toggleDayOff(Request $request)
    {
        $request->validate([
            'collaborator_id' => 'required|exists:collaborators,id',
            'date' => 'required|date',
            'type' => 'required|in:work,day_off',
        ]);

        $collaboratorId = $request->collaborator_id;
        $date = $request->date;
        $newType = $request->type;

        $schedule = WorkSchedule::where('collaborator_id', $collaboratorId)
            ->where('date', $date)
            ->first();

        // TRAVA DE SEGURANÇA: Se já existir e for um tipo protegido, bloqueia a alteração
        if ($schedule && in_array($schedule->type, ['medical_leave', 'maternity_leave', 'lack', 'vacation', 'holiday'])) {
            return response()->json([
                'success' => false,
                'message' => 'Este tipo de registro é gerenciado em outra tela.'
            ], 422);
        }

        $oldData = $schedule ? $schedule->toArray() : null;

        if ($schedule) {
            $schedule->type = $newType;
            $schedule->save();
        } else {
            WorkSchedule::create([
                'collaborator_id' => $collaboratorId,
                'date' => $date,
                'type' => $newType
            ]);
        }

        activity()
            ->causedBy(auth()->user())
            ->performedOn($schedule)
            ->withProperties([
                'collaborator_id' => $collaboratorId,
                'date' => $date,
                'old' => $oldData,
                'new' => $schedule->toArray(),
            ])
            ->log('Escala Alterada Manualmente');

        $labels = [
            'work' => 'T',
            'day_off' => 'F',
            'medical_leave' => 'A',
            'vacation' => 'V',
            'holiday' => 'H'
        ];

        return response()->json([
            'success' => true,
            'type' => $newType,
            'label' => $labels[$newType] ?? 'T'
        ]);
    }


    // Método para o botão Atualizar jornada
    public function recalculate(Request $request)
    {
        $request->merge([
            'month' => is_numeric($request->input('month')) ? (int) $request->input('month') : $request->input('month'),
            'year'  => is_numeric($request->input('year')) ? (int) $request->input('year') : $request->input('year'),
        ]);

        $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|digits:4',
            'open_sunday' => 'required|in:0,1',
            'generate_all_days' => 'required|in:0,1',
            'apply_vacations' => 'required|in:0,1',
            'apply_holidays' => 'required|in:0,1',
        ]);

        $month = (int) $request->input('month');
        $year = (int) $request->input('year');

        $openSunday = $request->input('open_sunday') == '1';
        $generateAllDays = $request->input('generate_all_days') == '1';
        $applyVacations = $request->input('apply_vacations') == '1';
        $applyHolidays = $request->input('apply_holidays') == '1';

        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = Carbon::create($year, $month, 1)->endOfMonth();

        $collaborators = Collaborator::query()
            ->where('status', 'active')
            ->whereIn('work_scale', ['6x1', '5x2'])
            ->get();

        DB::transaction(function () use ($collaborators, $startOfMonth, $endOfMonth, $openSunday, $applyVacations, $applyHolidays, $generateAllDays, $month, $year) {

            foreach ($collaborators as $collaborator) {

                // 1. REGRA DE FERIADOS (Se habilitado)
                if ($applyHolidays) {
                    $holidays = DB::table('holidays')->get();

                    foreach ($holidays as $holiday) {
                        $holidayDate = Carbon::parse($holiday->date);
                        $targetDate = null;

                        if ($holiday->type === 'appellant') {
                            $targetDate = Carbon::create($year, $holidayDate->month, $holidayDate->day);
                        } elseif ($holiday->type === 'unique') {
                            if ((int) $holidayDate->year === $year) {
                                $targetDate = $holidayDate;
                            }
                        }

                        if ($targetDate && $targetDate->between($startOfMonth, $endOfMonth)) {
                            WorkSchedule::updateOrCreate(
                                [
                                    'collaborator_id' => $collaborator->id,
                                    'date' => $targetDate->format('Y-m-d'),
                                ],
                                [
                                    'type' => 'holiday'
                                ]
                            );
                        }
                    }
                }

                // 2. REGRA DE DOMINGOS
                if ($openSunday) {
                    $current = $startOfMonth->copy();
                    while ($current <= $endOfMonth) {
                        if ($current->isSunday()) {
                            WorkSchedule::updateOrCreate(
                                [
                                    'collaborator_id' => $collaborator->id,
                                    'date' => $current->format('Y-m-d'),
                                ],
                                [
                                    'type' => 'day_off'
                                ]
                            );
                        }
                        $current->addDay();
                    }
                }

                // 3. REGRA DE FÉRIAS
                if ($applyVacations) {
                    $vacations = DB::table('vacations')
                        ->where('collaborator_id', $collaborator->id)
                        ->whereNull('deleted_at')
                        ->where('start_date', '<=', $endOfMonth->format('Y-m-d'))
                        ->where('end_date', '>=', $startOfMonth->format('Y-m-d'))
                        ->get();

                    foreach ($vacations as $vacation) {
                        $vacationStart = Carbon::parse($vacation->start_date);
                        $vacationEnd = Carbon::parse($vacation->end_date);

                        $periodStart = $vacationStart->max($startOfMonth);
                        $periodEnd = $vacationEnd->min($endOfMonth);

                        $current = $periodStart->copy();
                        while ($current <= $periodEnd) {
                            WorkSchedule::updateOrCreate(
                                [
                                    'collaborator_id' => $collaborator->id,
                                    'date' => $current->format('Y-m-d'),
                                ],
                                [
                                    'type' => 'vacation'
                                ]
                            );
                            $current->addDay();
                        }
                    }
                }

                // 4. GERAR TODOS OS DIAS
                if ($generateAllDays) {
                    $current = $startOfMonth->copy();
                    while ($current <= $endOfMonth) {
                        $dateStr = $current->format('Y-m-d');

                        $exists = WorkSchedule::where('collaborator_id', $collaborator->id)
                            ->where('date', $dateStr)
                            ->exists();

                        if (!$exists) {
                            WorkSchedule::create([
                                'collaborator_id' => $collaborator->id,
                                'date' => $dateStr,
                                'type' => 'work'
                            ]);
                        }

                        $current->addDay();
                    }
                }

                activity()
                    ->causedBy(auth()->user())
                    ->performedOn($collaborator)
                    ->withProperties([
                        'month' => $month,
                        'year' => $year,
                        'open_sunday' => $openSunday,
                        'generate_all_days' => $generateAllDays,
                        'apply_vacations' => $applyVacations,
                        'apply_holidays' => $applyHolidays,
                    ])
                    ->log('Jornada Recalculada');
            }
        });

        $monthPadded = str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        $yearShort = substr((string) $year, -2);

        return redirect()->route('vacation_manager.work_schedules.index', [
            'date' => "{$monthPadded}-{$yearShort}"
        ])->with('success', 'Jornada recalculada com sucesso!');
    }


    public function myscale($collaboratorId, $date)
    {
        $collaborator = Collaborator::findOrFail($collaboratorId);

        if ($date && preg_match('/^(\d{1,2})-(\d{2})$/', $date, $matches)) {
            $monthInt = (int) $matches[1];
            $yearInt = (int) ('20' . $matches[2]);

            if ($monthInt >= 1 && $monthInt <= 12) {
                $canonicalDate = str_pad((string) $monthInt, 2, '0', STR_PAD_LEFT) . '-' . $matches[2];

                // Redireciona 1-27 para 01-27 para manter uma única URL canônica
                if ($date !== $canonicalDate) {
                    return redirect()->route('vacation_manager.work_schedules.myscale', [
                        'collaborator' => $collaborator->id,
                        'date' => $canonicalDate,
                    ]);
                }

                $month = str_pad((string) $monthInt, 2, '0', STR_PAD_LEFT);
                $year = (string) $yearInt;
            } else {
                $month = date('m');
                $year = date('Y');
            }
        } else {
            $month = date('m');
            $year = date('Y');
        }

        $currentMonthYear = $month . '-' . substr($year, -2);
        $visibilityValue = WorkScheduleVisibility::where('month_year', $currentMonthYear)->value('visible');
        $isScheduleVisible = $visibilityValue === 'yes';

        // Se o usuário NÃO tiver permissão de editar/gerenciar escalas E o user_id do colaborador for diferente do usuário logado
        if (!auth()->user()->can('collaborators.workschedule.edit') && (int) $collaborator->user_id !== (int) auth()->id()) {
            abort(403, 'Acesso restrito. Você só pode visualizar a sua própria escala.');
        }

        try {
            $carbonDate = Carbon::createFromFormat('m-y', $date)->startOfMonth();
        } catch (\Exception $e) {
            try {
                $carbonDate = Carbon::createFromFormat('Y-m', $date)->startOfMonth();
            } catch (\Exception $ex) {
                $carbonDate = now()->startOfMonth();
            }
        }

        $startOfMonth = $carbonDate->copy()->startOfMonth();
        $endOfMonth = $carbonDate->copy()->endOfMonth();

        // Intervalo expandido da grade (cobre os dias das pontas que aparecem no calendário)
        $startDateGrid = $startOfMonth->copy()->startOfWeek(Carbon::SUNDAY);
        $endDateGrid = $endOfMonth->copy()->endOfWeek(Carbon::SATURDAY);

        // Coleta todos os month_year (m-y) presentes na grade (inclui mês anterior/próximo nas pontas)
        $gridMonthKeys = [];
        $cursorMonth = $startDateGrid->copy()->startOfMonth();
        $lastGridMonth = $endDateGrid->copy()->endOfMonth();

        while ($cursorMonth <= $lastGridMonth) {
            $gridMonthKeys[] = $cursorMonth->format('m-y');
            $cursorMonth->addMonth();
        }

        $gridMonthKeys = array_values(array_unique($gridMonthKeys));

        $visibilitiesByMonth = WorkScheduleVisibility::whereIn('month_year', $gridMonthKeys)
            ->pluck('visible', 'month_year');

        // Busca as escalas do colaborador abrangendo todo o período visível da grade
        $schedules = WorkSchedule::where('collaborator_id', $collaborator->id)
            ->whereBetween('date', [$startDateGrid->format('Y-m-d'), $endDateGrid->format('Y-m-d')])
            ->get()
            ->keyBy(function ($item) {
                return Carbon::parse($item->date)->format('Y-m-d');
            });

        $weeks = [];
        $week = [];
        $current = $startDateGrid->copy();

        while ($current <= $endDateGrid) {
            $week[] = $current->copy();
            if (count($week) == 7) {
                $weeks[] = $week;
                $week = [];
            }
            $current->addDay();
        }

        // Busca os feriados abrangendo todo o período visível da grade
        $uniqueHolidays = Holiday::where('type', 'unique')
            ->where('visible', 'yes')
            ->whereBetween('date', [$startDateGrid->format('Y-m-d'), $endDateGrid->format('Y-m-d')])
            ->get();

        $appellantHolidays = Holiday::where('type', 'appellant')
            ->where('visible', 'yes')
            ->get();

        $holidays = collect();

        foreach ($uniqueHolidays as $holiday) {
            $holidays->put(Carbon::parse($holiday->date)->format('Y-m-d'), $holiday);
        }

        $yearsInGrid = collect(range((int) $startDateGrid->format('Y'), (int) $endDateGrid->format('Y')))->unique();

        foreach ($appellantHolidays as $holiday) {
            $holidayDate = Carbon::parse($holiday->date);
            $m = (int) $holidayDate->format('m');
            $d = (int) $holidayDate->format('d');

            foreach ($yearsInGrid as $yr) {
                if ($m === 2 && $d === 29 && !Carbon::createFromDate($yr, 1, 1)->isLeapYear()) {
                    continue;
                }

                $occurrence = Carbon::createFromDate($yr, $m, $d)->format('Y-m-d');

                if ($occurrence >= $startDateGrid->format('Y-m-d') && $occurrence <= $endDateGrid->format('Y-m-d')) {
                    if (!$holidays->has($occurrence)) {
                        $holidays->put($occurrence, $holiday);
                    }
                }
            }
        }

        return view('vacation_manager.work_schedules.my_scale', compact(
            'collaborator',
            'carbonDate',
            'schedules',
            'holidays',
            'weeks',
            'startOfMonth',
            'isScheduleVisible',
            'visibilitiesByMonth'
        ));
    }


    public function releases(Request $request)
    {
        // Pega o valor do mês/ano vindo do filtro ou usa o mês atual como padrão
        $dateInput = $request->input('date', now()->format('m-y'));

        try {
            $carbonDate = Carbon::createFromFormat('m-y', $dateInput)->startOfMonth();
        } catch (\Exception $e) {
            try {
                $carbonDate = Carbon::createFromFormat('Y-m', $dateInput)->startOfMonth();
            } catch (\Exception $ex) {
                $carbonDate = now()->startOfMonth();
            }
        }

        $startOfMonth = $carbonDate->copy()->startOfMonth();
        $endOfMonth = $carbonDate->copy()->endOfMonth();

        // Verifica se o checkbox de exibir folgas está marcado (padrão: marcado/true)
        $showDayOff = $request->has('show_day_off') ? $request->input('show_day_off') == '1' : true;

        // Define quais tipos buscar com base no checkbox
        $types = ['holiday', 'medical_leave', 'maternity_leave', 'lack'];
        if ($showDayOff) {
            $types[] = 'day_off';
        }

        // Paginação com filtro de período e tipos
        $perPage = 15;
        $releases = WorkSchedule::with('collaborator')
            ->whereIn('type', $types)
            ->whereBetween('date', [$startOfMonth->format('Y-m-d'), $endOfMonth->format('Y-m-d')])
            ->orderBy('date', 'desc')
            ->paginate($perPage)
            ->appends($request->all()); // Mantém os filtros na paginação

        $collaborators = Collaborator::where('status', 'active')->orderBy('name')->get();

        // Formato para o input type="month" (YYYY-MM)
        $yearMonthValue = $carbonDate->format('Y-m');

        return view('vacation_manager.work_schedules.releases', compact(
            'releases',
            'collaborators',
            'carbonDate',
            'yearMonthValue',
            'showDayOff'
        ));
    }

    public function storeRelease(Request $request)
    {
        $request->validate([
            'collaborator_id' => 'required|exists:collaborators,id',
            'start_date' => 'required|date',
            // Adicionado 'lack' aqui
            'type' => 'required|in:medical_leave,maternity_leave,day_off,lack',
            'days_count' => 'required|integer|min:1',
        ]);

        $startDate = Carbon::parse($request->input('start_date'));
        $daysCount = (int) $request->input('days_count');
        $collaboratorId = $request->input('collaborator_id');
        $type = $request->input('type');

        for ($i = 0; $i < $daysCount; $i++) {
            $currentDate = $startDate->copy()->addDays($i)->format('Y-m-d');

            WorkSchedule::updateOrCreate(
                [
                    'collaborator_id' => $collaboratorId,
                    'date' => $currentDate,
                ],
                [
                    'type' => $type
                ]
            );
        }

        return redirect()->route('vacation_manager.work_schedules.releases')
            ->with('success', 'Lançamento(s) cadastrado(s) com sucesso!');
    }

    public function destroyRelease($id)
    {
        $schedule = WorkSchedule::findOrFail($id);
        $oldData = $schedule->toArray();

        activity()
            ->causedBy(auth()->user())
            ->performedOn($schedule)
            ->withProperties([
                'old' => $oldData,
                'new' => null,
            ])
            ->log('Lançamento Removido');
        $schedule->delete();



        return redirect()->route('vacation_manager.work_schedules.releases')
            ->with('success', 'Lançamento removido com sucesso!');
    }

    public function releasesReport(Request $request)
    {
        $dateInput = $request->input('date', now()->format('m-y'));

        try {
            $carbonDate = Carbon::createFromFormat('m-y', $dateInput)->startOfMonth();
        } catch (\Exception $e) {
            try {
                $carbonDate = Carbon::createFromFormat('Y-m', $dateInput)->startOfMonth();
            } catch (\Exception $ex) {
                $carbonDate = now()->startOfMonth();
            }
        }

        $startOfMonth = $carbonDate->copy()->startOfMonth();
        $endOfMonth = $carbonDate->copy()->endOfMonth();

        // Grade completa do calendário (Domingo da 1ª semana até Sábado da última)
        $startOfCalendar = $startOfMonth->copy()->subDays($startOfMonth->dayOfWeek);
        $endOfCalendar = $endOfMonth->copy()->addDays(6 - $endOfMonth->dayOfWeek);

        $collaborators = Collaborator::where('status', 'active')
            ->whereIn('work_scale', ['6x1', '5x2'])
            ->orderBy('name', 'asc')
            ->with(['workSchedules' => function ($query) use ($startOfCalendar, $endOfCalendar) {
                $query->whereBetween('date', [$startOfCalendar->format('Y-m-d'), $endOfCalendar->format('Y-m-d')])
                    ->whereIn('type', ['day_off', 'medical_leave', 'maternity_leave', 'vacation', 'lack', 'holiday'])
                    ->orderBy('date', 'asc');
            }])
            ->get();

        $period = CarbonPeriod::create($startOfCalendar, $endOfCalendar);
        $daysList = [];
        foreach ($period as $dt) {
            $daysList[] = $dt->copy();
        }

        $schedulesMap = [];
        $reportRows = [];

        foreach ($collaborators as $collaborator) {
            $grouped = [
                'day_off' => [],
                'medical_leave' => [],
                'vacation' => [],
                'maternity_leave' => [],
                'lack' => [],
                'holiday' => [],
            ];

            foreach ($collaborator->workSchedules as $schedule) {
                $dateKey = Carbon::parse($schedule->date)->format('Y-m-d');
                $schedulesMap[$collaborator->id][$dateKey] = $schedule;

                $scheduleDate = Carbon::parse($schedule->date);
                if ($scheduleDate->between($startOfMonth, $endOfMonth)) {
                    $day = (int) $scheduleDate->format('d');
                    if (isset($grouped[$schedule->type])) {
                        $grouped[$schedule->type][] = $day;
                    }
                }
            }

            $parts = [];

            if (!empty($grouped['day_off'])) {
                $parts[] = '<strong>Folgas:</strong> ' . implode(', ', array_map(fn($d) => str_pad($d, 2, '0', STR_PAD_LEFT), $grouped['day_off']));
            }

            if (!empty($grouped['medical_leave'])) {
                $parts[] = '<strong>Atestado:</strong> ' . $this->formatDateRanges($grouped['medical_leave']);
            }

            if (!empty($grouped['vacation'])) {
                $parts[] = '<strong>Férias:</strong> ' . $this->formatDateRanges($grouped['vacation']);
            }

            if (!empty($grouped['maternity_leave'])) {
                $parts[] = '<strong>Licença:</strong> ' . $this->formatDateRanges($grouped['maternity_leave']);
            }

            if (!empty($grouped['lack'])) {
                $parts[] = '<strong>Falta:</strong> ' . $this->formatDateRanges($grouped['lack']);
            }

            if (!empty($grouped['holiday'])) {
                $parts[] = '<strong>Feriado:</strong> ' . $this->formatDateRanges($grouped['holiday']);
            }

            $totalDayOff = count(array_unique($grouped['day_off']));

            if (!empty($parts)) {
                $reportRows[] = [
                    'name' => $collaborator->name ?? $collaborator->nome,
                    'summary' => implode(' &nbsp; ', $parts),
                    'total_day_off' => $totalDayOff,
                ];
            }
        }

        /*Opções globais caso existam no appOptions ou SettingService
        $appOptions = [
            'logo' => class_exists(SettingService::class) && method_exists(SettingService::class, 'get')
                ? (SettingService::get('logo') ?? '')
                : '',
            'enterprise' => class_exists(SettingService::class) && method_exists(SettingService::class, 'get')
                ? (SettingService::get('enterprise') ?? config('app.name'))
                : config('app.name'),
            'scale_report_header' => class_exists(SettingService::class) && method_exists(SettingService::class, 'get')
                ? (SettingService::get('scale_report_header') ?? '')
                : '',
        ];*/

        return view('vacation_manager.work_schedules.releases_report', compact(
            'reportRows',
            'collaborators',
            'daysList',
            'schedulesMap',
            'startOfMonth',
            'carbonDate'
        ));
    }

    private function formatDateRanges(array $days): string
    {
        $days = array_values(array_unique($days));
        sort($days);

        $ranges = [];
        $start = null;
        $prev = null;

        foreach ($days as $day) {
            if ($start === null) {
                $start = $day;
                $prev = $day;
            } elseif ($day === $prev + 1) {
                $prev = $day;
            } else {
                $ranges[] = ($start === $prev)
                    ? str_pad($start, 2, '0', STR_PAD_LEFT)
                    : str_pad($start, 2, '0', STR_PAD_LEFT) . '-' . str_pad($prev, 2, '0', STR_PAD_LEFT);
                $start = $day;
                $prev = $day;
            }
        }

        if ($start !== null) {
            $ranges[] = ($start === $prev)
                ? str_pad($start, 2, '0', STR_PAD_LEFT)
                : str_pad($start, 2, '0', STR_PAD_LEFT) . '-' . str_pad($prev, 2, '0', STR_PAD_LEFT);
        }

        return implode(', ', $ranges);
    }

    public function daysOffCalendar($date = null)
    {
        if ($date && preg_match('/^(\d{2})-(\d{2})$/', $date, $matches)) {
            $month = $matches[1];
            $year = '20' . $matches[2];
        } else {
            $month = date('m');
            $year = date('Y');
        }

        $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endOfMonth = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $startOfCalendar = $startOfMonth->copy()->subDays($startOfMonth->dayOfWeek);
        $endOfCalendar = $endOfMonth->copy()->addDays(6 - $endOfMonth->dayOfWeek);

        $colaboradores = Collaborator::query()
            ->where('status', 'active')
            ->whereIn('work_scale', ['6x1', '5x2'])
            ->orderBy('scale_group', 'asc')
            ->orderBy('name', 'asc')
            ->with(['workSchedules' => function ($query) use ($startOfCalendar, $endOfCalendar) {
                $query->whereBetween('date', [$startOfCalendar, $endOfCalendar]);
            }])
            ->get();

        $period = CarbonPeriod::create($startOfCalendar, $endOfCalendar);
        $daysList = [];
        foreach ($period as $dt) {
            $daysList[] = $dt->copy();
        }

        $schedulesMap = [];
        foreach ($colaboradores as $colaborador) {
            foreach ($colaborador->workSchedules as $schedule) {
                $dateKey = $schedule->date->format('Y-m-d');
                $schedulesMap[$colaborador->id][$dateKey] = $schedule;
            }
        }

        return view('vacation_manager.work_schedules.days_off_calendar', compact(
            'colaboradores',
            'daysList',
            'schedulesMap',
            'month',
            'year',
            'startOfMonth'
        ));
    }

    public function assignDayOff(Request $request)
    {
        $request->validate([
            'collaborator_id' => 'required|exists:collaborators,id',
            'date' => 'required|date',
            'type' => 'required|in:work,day_off',
        ]);

        $collaboratorId = $request->collaborator_id;
        $date = $request->date;
        $newType = $request->type;

        $schedule = WorkSchedule::where('collaborator_id', $collaboratorId)
            ->where('date', $date)
            ->first();

        // Mesma trava de segurança da grade principal
        if ($schedule && in_array($schedule->type, ['medical_leave', 'maternity_leave', 'lack', 'vacation', 'holiday'])) {
            return response()->json([
                'success' => false,
                'message' => 'Este colaborador possui férias, atestado, falta ou feriado lançado neste dia.'
            ], 422);
        }

        $oldData = $schedule ? $schedule->toArray() : null;

        if ($schedule) {
            $schedule->type = $newType;
            $schedule->save();
        } else {
            $schedule = WorkSchedule::create([
                'collaborator_id' => $collaboratorId,
                'date' => $date,
                'type' => $newType,
            ]);
        }

        activity()
            ->causedBy(auth()->user())
            ->performedOn($schedule)
            ->withProperties([
                'collaborator_id' => $collaboratorId,
                'date' => $date,
                'old' => $oldData,
                'new' => $schedule->toArray(),
            ])
            ->log($newType === 'day_off' ? 'Folga Adicionada pelo Calendário' : 'Folga Removida pelo Calendário');

        return response()->json([
            'success' => true,
            'message' => $newType === 'day_off' ? 'Folga adicionada com sucesso!' : 'Folga removida com sucesso!'
        ]);
    }

    public function toggleVisibility(string $monthYear)
    {
        $normalized = preg_match('/^(\d{1,2})-(\d{2})$/', $monthYear, $matches)
            ? str_pad((string) (int) $matches[1], 2, '0', STR_PAD_LEFT) . '-' . $matches[2]
            : $monthYear;

        $record = WorkScheduleVisibility::where('month_year', $normalized)->first();

        if (!$record) {
            $record = WorkScheduleVisibility::create([
                'month_year' => $normalized,
                'visible' => 'yes',
            ]);
            $newState = 'yes';
        } else {
            $newState = $record->visible === 'yes' ? 'no' : 'yes';
            $record->update(['visible' => $newState]);
        }

        activity()
            ->causedBy(auth()->user())
            ->performedOn($record)
            ->withProperties([
                'month_year' => $normalized,
                'visible' => $newState,
            ])
            ->log('Visibilidade da escala alterada');

        return back()->with(
            'success',
            $newState === 'yes'
                ? "Escala {$normalized} marcada como visível para a equipe."
                : "Escala {$normalized} marcada como oculta para a equipe."
        );
    }


    public function applyWeeksPattern(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'collaborator_ids' => 'required|array|min:1',
            'collaborator_ids.*' => 'integer|exists:collaborators,id',
            'even_week_action' => 'required|in:saturday,midweek,none',
            'odd_week_action' => 'required|in:saturday,midweek,none',
        ]);

        $startDate = Carbon::parse($request->input('start_date'))->startOfDay();
        $endDate = Carbon::parse($request->input('end_date'))->startOfDay();
        $collaboratorIds = array_map('intval', $request->input('collaborator_ids'));
        $evenAction = $request->input('even_week_action');
        $oddAction = $request->input('odd_week_action');

        $collaborators = Collaborator::query()
            ->whereIn('id', $collaboratorIds)
            ->where('status', 'active')
            ->get();

        // Agrupa APENAS os dias dentro de [$startDate, $endDate] por semana (Domingo a Sábado)
        $weeks = [];
        $current = $startDate->copy();
        while ($current <= $endDate) {
            $weekStart = $current->copy()->startOfWeek(Carbon::SUNDAY);
            $weekKey = $weekStart->format('Y-m-d');
            $weeks[$weekKey]['start'] = $weekStart;
            $weeks[$weekKey]['days'][] = $current->copy();
            $current->addDay();
        }

        // Calcula o número da semana do ano (Semana 1 = primeiro domingo do ano, ex: 03/01/2027)
        $getYearWeekNumber = function (Carbon $weekStart): ?int {
            $year = (int) $weekStart->year;
            $firstWeekSunday = Carbon::create($year, 1, 1);
            if (!$firstWeekSunday->isSunday()) {
                $firstWeekSunday = $firstWeekSunday->next(Carbon::SUNDAY);
            }

            if ($weekStart->lt($firstWeekSunday)) {
                return null;
            }

            return (int) ($firstWeekSunday->diffInWeeks($weekStart) + 1);
        };

        // Busca folgas (day_off) existentes no intervalo para saber quais dias úteis já têm folga
        $occupiedByDate = [];
        $allExistingOff = WorkSchedule::where('type', 'day_off')
            ->whereBetween('date', [
                $startDate->copy()->subDays(14)->format('Y-m-d'),
                $endDate->copy()->addDays(7)->format('Y-m-d'),
            ])
            ->get();

        foreach ($allExistingOff as $offRow) {
            $dStr = Carbon::parse($offRow->date)->format('Y-m-d');
            $occupiedByDate[$dStr][(int) $offRow->collaborator_id] = true;
        }

        // Descobre a última folga de meio de semana (seg a sex) de cada colaborador antes de $startDate
        $lastWeekdayIndexByCollaborator = [];
        foreach ($collaborators as $collaborator) {
            $cId = (int) $collaborator->id;
            $lastOff = WorkSchedule::where('collaborator_id', $cId)
                ->where('type', 'day_off')
                ->where('date', '<', $startDate->format('Y-m-d'))
                ->orderBy('date', 'desc')
                ->get()
                ->first(function ($row) {
                    $dt = Carbon::parse($row->date);
                    return !$dt->isSaturday() && !$dt->isSunday();
                });

            // dayOfWeekIso: 1 = Seg, 2 = Ter, 3 = Qua, 4 = Qui, 5 = Sex
            $lastWeekdayIndexByCollaborator[$cId] = $lastOff
                ? (int) Carbon::parse($lastOff->date)->dayOfWeekIso
                : 0;
        }

        foreach ($weeks as $weekData) {
            $weekNumber = $getYearWeekNumber($weekData['start']);
            if ($weekNumber === null) {
                continue;
            }

            $action = ($weekNumber % 2 === 0) ? $evenAction : $oddAction;
            if ($action === 'none') {
                continue;
            }

            // Dias úteis (segunda a sexta) da semana dentro do intervalo solicitado
            $weekdaysInRange = array_values(array_filter($weekData['days'], function (Carbon $d) use ($startDate, $endDate) {
                return $d->betweenIncluded($startDate, $endDate) && !$d->isSaturday() && !$d->isSunday();
            }));

            foreach ($collaborators as $collaborator) {
                $cId = (int) $collaborator->id;

                if ($action === 'saturday') {
                    foreach ($weekData['days'] as $day) {
                        if ($day->isSaturday() && $day->betweenIncluded($startDate, $endDate)) {
                            $dateStr = $day->format('Y-m-d');
                            $this->saveDayOff($cId, $dateStr);
                            $occupiedByDate[$dateStr][$cId] = true;
                        }
                    }
                    continue;
                }

                if ($action === 'midweek') {
                    if (empty($weekdaysInRange)) {
                        continue;
                    }

                    // Próximo dia da semana (1=Seg .. 5=Sex) a partir da última folga desse colaborador
                    $prevIsoDay = $lastWeekdayIndexByCollaborator[$cId] ?? 0;
                    $desiredIsoDay = ($prevIsoDay >= 1 && $prevIsoDay < 5) ? ($prevIsoDay + 1) : 1;

                    // Encontra a data correspondente ao $desiredIsoDay dentro dos dias úteis da semana
                    $candidate = null;
                    foreach ($weekdaysInRange as $wd) {
                        if ((int) $wd->dayOfWeekIso === $desiredIsoDay) {
                            $candidate = $wd->copy();
                            break;
                        }
                    }
                    if (!$candidate) {
                        $candidate = $weekdaysInRange[0]->copy();
                    }

                    $chosenDate = null;

                    // 1.ª busca: a partir do dia desejado até o último dia útil da semana, procura dia sem ninguém de folga
                    $startIdx = 0;
                    foreach ($weekdaysInRange as $idx => $wd) {
                        if ($wd->gte($candidate)) {
                            $startIdx = $idx;
                            break;
                        }
                    }

                    for ($i = $startIdx; $i < count($weekdaysInRange); $i++) {
                        $probeStr = $weekdaysInRange[$i]->format('Y-m-d');
                        if (empty($occupiedByDate[$probeStr])) {
                            $chosenDate = $weekdaysInRange[$i]->copy();
                            break;
                        }
                    }

                    // 2.ª busca: se não houver dia livre até o fim da semana, tenta antes de $startIdx dentro da semana
                    if (!$chosenDate) {
                        for ($i = 0; $i < $startIdx; $i++) {
                            $probeStr = $weekdaysInRange[$i]->format('Y-m-d');
                            if (empty($occupiedByDate[$probeStr])) {
                                $chosenDate = $weekdaysInRange[$i]->copy();
                                break;
                            }
                        }
                    }

                    // Se todos os dias úteis da semana já tiverem folga, lança no candidato mesmo assim (permitindo 2 no dia)
                    if (!$chosenDate) {
                        $chosenDate = $candidate->copy();
                    }

                    $chosenStr = $chosenDate->format('Y-m-d');
                    $this->saveDayOff($cId, $chosenStr);

                    $occupiedByDate[$chosenStr][$cId] = true;
                    $lastWeekdayIndexByCollaborator[$cId] = (int) $chosenDate->dayOfWeekIso;
                }
            }
        }

        foreach ($collaborators as $collaborator) {
            activity()
                ->causedBy(auth()->user())
                ->performedOn($collaborator)
                ->withProperties([
                    'start_date' => $startDate->format('Y-m-d'),
                    'end_date' => $endDate->format('Y-m-d'),
                    'even_week_action' => $evenAction,
                    'odd_week_action' => $oddAction,
                ])
                ->log('Folgas por Semanas Pares/Ímpares Aplicadas');
        }

        $monthPadded = $startDate->format('m');
        $yearShort = $startDate->format('y');

        $monthPadded = $startDate->format('m');
        $yearShort = $startDate->format('y');

        return redirect()->back()->with('success', 'Folgas das semanas  aplicadas com sucesso!')
            ->getTargetUrl()
            ? redirect()->back()->with('success', 'Folgas das semanas aplicadas com sucesso!')
            : redirect()->route('vacation_manager.work_schedules.index', [
                'date' => "{$monthPadded}-{$yearShort}",
            ])->with('success', 'Folgas das semanas  aplicadas com sucesso!');
    }

    private function saveDayOff(int $collaboratorId, string $date): void
    {
        $schedule = WorkSchedule::where('collaborator_id', $collaboratorId)
            ->where('date', $date)
            ->first();

        // Respeita registros protegidos (férias, atestados, licenças, faltas, feriados)
        if ($schedule && in_array($schedule->type, ['medical_leave', 'maternity_leave', 'lack', 'vacation', 'holiday'])) {
            return;
        }

        WorkSchedule::updateOrCreate(
            [
                'collaborator_id' => $collaboratorId,
                'date' => $date,
            ],
            [
                'type' => 'day_off',
            ]
        );
    }
}
