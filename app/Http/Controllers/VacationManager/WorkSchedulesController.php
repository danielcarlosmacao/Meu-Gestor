<?php

namespace App\Http\Controllers\VacationManager;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\WorkSchedule;
use App\Models\Collaborator;
use App\Models\WorkScheduleVisibility;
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

        return view('vacation_manager.work_schedules.my_scale', compact(
            'collaborator',
            'carbonDate',
            'schedules',
            'weeks',
            'startOfMonth',
            'isScheduleVisible'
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
}
