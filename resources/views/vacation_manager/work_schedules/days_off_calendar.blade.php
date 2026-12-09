@extends('layouts.header')

@section('title', 'Calendário de Folgas')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/vacation-manager-module.css') }}">
    <style>
        .calendar-month-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 8px;
        }

        .calendar-weekday-header {
            font-weight: bold;
            text-align: center;
            background-color: #f8f9fa;
            padding: 10px;
            font-size: 0.85rem;
            border-radius: 6px;
            border: 1px solid #e9ecef;
        }

        .calendar-day-box {
            min-height: 120px;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            padding: 8px;
            background-color: #fff;
            display: flex;
            flex-direction: column;
            cursor: pointer;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.1s ease;
        }

        .calendar-day-box:hover {
            border-color: #f59e0b;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .calendar-day-box.other-month {
            background-color: #f8f9fa;
            opacity: 0.55;
        }

        .calendar-day-number {
            font-weight: bold;
            font-size: 0.85rem;
            margin-bottom: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .calendar-day-content {
            font-size: 0.75rem;
            overflow-y: auto;
            max-height: 95px;
        }

        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            @page {
                size: A4 landscape;
                margin: 8mm;
            }

            body * {
                visibility: hidden;
            }

            #calendar-print-area,
            #calendar-print-area * {
                visibility: visible;
            }

            #calendar-print-area {
                position: absolute !important;
                left: 0 !important;
                top: 0 !important;
                width: 100% !important;
                box-shadow: none !important;
                border: none !important;
            }

            .no-print {
                display: none !important;
            }

            .calendar-day-box {
                min-height: 85px !important;
                page-break-inside: avoid;
            }

            .calendar-day-content {
                max-height: none !important;
                overflow: visible !important;
            }
        }
    </style>
@endpush

@section('content')
    <div class="container-fluid px-4 py-4">
        <!-- Cabeçalho -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
            <div>
                <h1 class="h3 mb-0 text-gray-800">
                    <i class="bi bi-calendar-week me-2 text-warning"></i>Calendário de Folgas
                </h1>
                <p class="text-muted mb-0">Clique em qualquer dia do calendário para adicionar ou gerenciar folgas.</p>
            </div>

            <div class="d-flex align-items-center gap-2">
                @php
                    $currentPeriod = \Carbon\Carbon::createFromDate($year, $month, 1)->startOfMonth();
                    $prevPeriod = $currentPeriod->copy()->subMonth();
                    $nextPeriod = $currentPeriod->copy()->addMonth();
                    $prevUrl = route('vacation_manager.work_schedules.days_off', [
                        'date' => $prevPeriod->format('m-y'),
                    ]);
                    $nextUrl = route('vacation_manager.work_schedules.days_off', [
                        'date' => $nextPeriod->format('m-y'),
                    ]);
                @endphp

                <!-- Seletor de Mês e Ano com setas -->
                <div class="d-flex align-items-center bg-white border rounded px-2 py-1 shadow-sm gap-1">
                    <a href="{{ $prevUrl }}" id="btnPrevMonthYear"
                        class="btn btn-sm btn-light border-0 px-2 py-1 text-secondary"
                        title="Mês anterior ({{ $prevPeriod->translatedFormat('M/Y') }})">
                        <i class="bi bi-chevron-left"></i>
                    </a>

                    <div class="d-flex align-items-center px-1">
                        <label for="monthYearPicker"
                            class="form-label mb-0 me-2 fw-semibold text-secondary small">Mês/Ano:</label>
                        <input type="month" id="monthYearPicker"
                            value="{{ $year }}-{{ str_pad($month, 2, '0', STR_PAD_LEFT) }}"
                            class="form-control form-control-sm border-0 shadow-none p-0" style="width: auto;">
                    </div>

                    <a href="{{ $nextUrl }}" id="btnNextMonthYear"
                        class="btn btn-sm btn-light border-0 px-2 py-1 text-secondary"
                        title="Próximo mês ({{ $nextPeriod->translatedFormat('M/Y') }})">
                        <i class="bi bi-chevron-right"></i>
                    </a>
                </div>

                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                    <i class="bi bi-printer me-1"></i> Imprimir
                </button>

                <a href="{{ route('vacation_manager.work_schedules.index', ['date' => str_pad($month, 2, '0', STR_PAD_LEFT) . '-' . substr($year, -2)]) }}"
                    class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-table me-1"></i> Grade Completa
                </a>
                @can('collaborators.workschedule.edit')
                    <button type="button" class="btn dcm-btn-primary text-dark btn-sm fw-semibold" data-bs-toggle="modal"
                        data-bs-target="#weeksPatternModal">
                        <i class="bi bi-calendar2-week me-1"></i>Folgas automáticas
                    </button>
                @endcan
            </div>
        </div>

        <!-- Card Principal do Calendário -->
        <div class="card shadow-sm border-0" id="calendar-print-area">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold text-secondary text-capitalize">
                    {{ $startOfMonth->translatedFormat('F / Y') }}
                </h5>
                <span class="badge bg-light text-dark border no-print">
                    <i class="bi bi-hand-index-thumb me-1 text-warning"></i> Clique no dia para lançar folga
                </span>

            </div>

            <div class="card-body bg-white">
                <!-- Cabeçalho dos Dias da Semana -->
                <div class="calendar-month-grid mb-2">
                    <div class="calendar-weekday-header text-danger">Dom</div>
                    <div class="calendar-weekday-header">Seg</div>
                    <div class="calendar-weekday-header">Ter</div>
                    <div class="calendar-weekday-header">Qua</div>
                    <div class="calendar-weekday-header">Qui</div>
                    <div class="calendar-weekday-header">Sex</div>
                    <div class="calendar-weekday-header">Sáb</div>
                </div>

                <!-- Grid de Dias do Mês -->
                <div class="calendar-month-grid">
                    @foreach ($daysList as $dt)
                        @php
                            $isCurrentMonth = $dt->month == $startOfMonth->month;
                            $dateKey = $dt->format('Y-m-d');
                            $dateFormatted = $dt->format('d/m/Y');

                            $folgasNoDia = [];
                            $colaboradoresElegiveis = 0;

                            foreach ($colaboradores as $colaborador) {
                                $schedule = $schedulesMap[$colaborador->id][$dateKey] ?? null;

                                if ($schedule && $schedule->type === 'vacation') {
                                    continue;
                                }

                                $colaboradoresElegiveis++;

                                if ($schedule && $schedule->type === 'day_off') {
                                    $folgasNoDia[] = [
                                        'id' => $colaborador->id,
                                        'full_name' => trim($colaborador->name ?? $colaborador->nome),
                                        'short_name' => explode(' ', trim($colaborador->name ?? $colaborador->nome))[0],
                                    ];
                                }
                            }

                            $isEveryoneOff =
                                $colaboradoresElegiveis > 0 && count($folgasNoDia) === $colaboradoresElegiveis;
                        @endphp

                        <div class="calendar-day-box {{ !$isCurrentMonth ? 'other-month' : '' }}"
                            data-date="{{ $dateKey }}" data-date-formatted="{{ $dateFormatted }}"
                            data-folgas='@json($folgasNoDia)'>

                            <div class="calendar-day-number text-muted">
                                <i class="bi bi-plus-circle text-warning opacity-75 no-print"
                                    style="font-size: 0.75rem;"></i>
                                <span>{{ $dt->format('d/m') }}</span>
                            </div>

                            <div class="calendar-day-content">
                                @if ($isEveryoneOff)
                                    <span
                                        class="badge bg-danger text-white border border-danger px-1 py-1 w-100 text-center"
                                        style="font-size: 0.7rem;" title="Todos os colaboradores estão de folga neste dia">
                                        <i class="bi bi-people-fill me-1"></i>Todos de folga
                                    </span>
                                @elseif(count($folgasNoDia) > 0)
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach ($folgasNoDia as $item)
                                            <span
                                                class="badge bg-warning-subtle text-dark border border-warning px-1 py-1 text-truncate"
                                                style="font-size: 0.7rem; max-width: 100%;"
                                                title="{{ $item['full_name'] }}">
                                                {{ $item['short_name'] }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: Adicionar / Gerenciar Folga no Dia Clicado -->
    <div class="modal fade" id="addDayOffModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-secondary">
                        <i class="bi bi-calendar-plus me-2 text-warning"></i>
                        Folgas do dia <span id="modalDateDisplay" class="text-dark"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <input type="hidden" id="selectedDayDate">

                    @can('collaborators.workschedule.edit')
                        <form id="formAddDayOff" class="mb-3">
                            <label for="collaboratorSelect" class="form-label fw-semibold">
                                Adicionar folga para o colaborador:
                            </label>
                            <div class="input-group">
                                <select id="collaboratorSelect" class="form-select" required>
                                    <option value="">Selecione um colaborador...</option>
                                    @foreach ($colaboradores as $colaborador)
                                        <option value="{{ $colaborador->id }}">
                                            {{ $colaborador->name ?? $colaborador->nome }} ({{ $colaborador->work_scale }})
                                        </option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn dcm-btn-primary fw-semibold" id="btnSaveDayOff">
                                    <i class="bi bi-plus-lg me-1"></i> Adicionar
                                </button>
                            </div>
                        </form>
                    @endcan

                    <hr class="my-3">

                    <div>
                        <h6 class="fw-semibold text-muted small text-uppercase mb-2">
                            Colaboradores de folga neste dia:
                        </h6>
                        <ul class="list-group list-group-flush" id="currentDayOffList">
                            <!-- Preenchido via JavaScript ao clicar no dia -->
                        </ul>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>


    @include('vacation_manager.work_schedules.partials.weeks_pattern_modal')
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const canEdit = @json(auth()->user()->can('collaborators.workschedule.edit'));
            const assignUrl = "{{ route('vacation_manager.work_schedules.days_off.assign') }}";
            const csrfToken = "{{ csrf_token() }}";

            // Navegação de Mês/Ano (input + setas)
            const picker = document.getElementById('monthYearPicker');
            const btnPrev = document.getElementById('btnPrevMonthYear');
            const btnNext = document.getElementById('btnNextMonthYear');

            function buildMonthUrl(yearFull, monthNum) {
                const m = String(monthNum).padStart(2, '0');
                const yShort = String(yearFull).slice(-2);
                return `/vacation_manager/work_schedules/days_off/${m}-${yShort}`;
            }

            if (picker) {
                picker.addEventListener('change', function() {
                    if (!this.value) return;
                    const [yearFull, month] = this.value.split('-');
                    window.location.href = buildMonthUrl(yearFull, month);
                });
            }
            // Referências do Modal
            const modalElement = document.getElementById('addDayOffModal');
            const modalInstance = new bootstrap.Modal(modalElement);
            const modalDateDisplay = document.getElementById('modalDateDisplay');
            const selectedDayDate = document.getElementById('selectedDayDate');
            const collaboratorSelect = document.getElementById('collaboratorSelect');
            const currentDayOffList = document.getElementById('currentDayOffList');
            const formAddDayOff = document.getElementById('formAddDayOff');

            // Clique em qualquer dia do calendário
            document.querySelectorAll('.calendar-day-box').forEach(box => {
                box.addEventListener('click', function() {
                    const date = this.dataset.date;
                    const dateFormatted = this.dataset.dateFormatted;
                    const folgas = JSON.parse(this.dataset.folgas || '[]');

                    selectedDayDate.value = date;
                    modalDateDisplay.textContent = dateFormatted;

                    // Reseta opções do select e desabilita quem já está de folga neste dia
                    if (collaboratorSelect) {
                        collaboratorSelect.value = '';
                        const idsDeFolga = folgas.map(f => String(f.id));
                        Array.from(collaboratorSelect.options).forEach(opt => {
                            if (!opt.value) return;
                            opt.disabled = idsDeFolga.includes(opt.value);
                        });
                    }

                    // Renderiza lista de quem já está de folga no dia
                    currentDayOffList.innerHTML = '';
                    if (folgas.length === 0) {
                        currentDayOffList.innerHTML = `
                            <li class="list-group-item text-muted fst-italic small px-0">
                                Nenhuma folga lançada para este dia.
                            </li>`;
                    } else {
                        folgas.forEach(item => {
                            const li = document.createElement('li');
                            li.className =
                                'list-group-item d-flex justify-content-between align-items-center px-0 py-2';
                            li.innerHTML = `
                                <span class="fw-medium">
                                    <i class="bi bi-person-check text-warning me-2"></i>${item.full_name}
                                </span>
                                ${canEdit ? `
                                                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-remove-dayoff"
                                                        data-collaborator-id="${item.id}" title="Remover folga">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                ` : ''}
                            `;
                            currentDayOffList.appendChild(li);
                        });
                    }

                    modalInstance.show();
                });
            });

            // Função para salvar (adicionar ou remover) via AJAX
            function sendDayOffRequest(collaboratorId, date, type) {
                fetch(assignUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            collaborator_id: collaboratorId,
                            date: date,
                            type: type
                        })
                    })
                    .then(async response => {
                        const data = await response.json();
                        if (!response.ok || !data.success) {
                            throw new Error(data.message || 'Erro ao atualizar folga.');
                        }
                        window.location.reload();
                    })
                    .catch(error => {
                        alert(error.message);
                    });
            }

            // Envio do formulário para adicionar folga
            if (formAddDayOff) {
                formAddDayOff.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const collaboratorId = collaboratorSelect.value;
                    const date = selectedDayDate.value;
                    if (!collaboratorId || !date) return;

                    const btn = document.getElementById('btnSaveDayOff');
                    btn.disabled = true;
                    sendDayOffRequest(collaboratorId, date, 'day_off');
                });
            }

            // Clique no botão de remover folga dentro do modal
            currentDayOffList.addEventListener('click', function(e) {
                const btn = e.target.closest('.btn-remove-dayoff');
                if (!btn) return;

                const collaboratorId = btn.dataset.collaboratorId;
                const date = selectedDayDate.value;
                btn.disabled = true;
                sendDayOffRequest(collaboratorId, date, 'work');
            });
        });
    </script>
@endpush
