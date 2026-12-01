<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Escala de {{ $carbonDate->translatedFormat('F') }} de {{ $carbonDate->format('Y') }}</title>
    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, Helvetica, sans-serif;
        }

        body {
            margin: 20px;
            color: #111;
            background: #f3f4f6;
        }

        .actions-bar {
            max-width: 1000px;
            margin: 0 auto 15px auto;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .btn {
            padding: 8px 16px;
            border: 1px solid #cbd5e1;
            background: #fff;
            cursor: pointer;
            border-radius: 4px;
            font-size: 13px;
            color: #1e293b;
        }

        .btn-primary {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }

        /* =========================================
       PÁGINA 1 — RESUMO CONTABILIDADE
       ========================================= */
        .page-summary {
            max-width: 1000px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #d1d5db;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }

        .summary-table th,
        .summary-table td {
            border: 1px solid #e5e7eb;
            padding: 12px 14px;
        }

        .report-top-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 14px 18px;
        }

        .report-logo {
            max-height: 48px;
            max-width: 150px;
            object-fit: contain;
        }

        .report-title {
            flex: 1;
            text-align: center;
            font-size: 24px;
            font-weight: normal;
            margin: 0;
        }

        .report-sub-row {
            text-align: center;
            font-size: 14px;
            padding: 10px 14px;
        }

        .report-custom-header {
            text-align: center;
            font-size: 13px;
            padding: 14px;
            min-height: 54px;
        }

        .col-name {
            width: 28%;
            font-size: 15px;
            vertical-align: middle;
        }

        .col-details {
            width: 54%;
            font-size: 14px;
            vertical-align: bottom;
            padding-top: 24px;
        }

        .col-total {
            width: 18%;
            font-size: 15px;
            font-weight: bold;
            text-align: right;
            vertical-align: middle;
            white-space: nowrap;
        }

        /* =========================================
       PÁGINA 2 — CALENDÁRIO MENSAL (HORIZONTAL)
       ========================================= */
        .page-calendar {
            max-width: 1200px;
            margin: 24px auto 0 auto;
            background: #fff;
            border: 1px solid #d1d5db;
            padding: 12px 14px;
        }

        .calendar-header-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 6px;
        }

        .calendar-header-title h2 {
            margin: 0;
            font-size: 16px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 4px;
        }

        .weekday-box {
            text-align: center;
            font-weight: bold;
            font-size: 11px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 4px;
            border-radius: 3px;
        }

        .weekday-box.sunday {
            color: #dc2626;
        }

        .day-cell {
            min-height: 76px;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 4px;
            background: #fff;
            display: flex;
            flex-direction: column;
        }

        .day-cell.other-month {
            background: #f8fafc;
            opacity: 0.55;
        }

        .day-number {
            font-size: 10px;
            font-weight: bold;
            color: #475569;
            text-align: right;
            margin-bottom: 2px;
            line-height: 1;
        }

        .day-events {
            display: flex;
            flex-wrap: wrap;
            gap: 2px;
        }

        .evt-badge {
            display: inline-block;
            font-size: 9.5px;
            font-weight: bold;
            line-height: 1.15;
            padding: 1.5px 4px;
            border-radius: 3px;
            white-space: nowrap;
        }

        .evt-day_off {
            background-color: #fef08a;
            color: #854d0e;
            border: 1px solid #eab308;
        }

        .evt-medical_leave {
            background-color: #fee2e2;
            color: #991b1b;
            border: 1px solid #ef4444;
        }

        .evt-vacation {
            background-color: #dbeafe;
            color: #1e40af;
            border: 1px solid #3b82f6;
        }

        .evt-maternity_leave {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #22c55e;
        }

        .evt-lack {
            background-color: #35393d;
            color: #ffffff;
            border: 1px solid #1e293b;
        }

        .evt-holiday {
            background-color: #f3e8ff;
            color: #6b21a8;
            border: 1px solid #a855f7;
        }

        /* Menu informativo de cores abaixo do calendário */
        .legend-box {
            margin-top: 8px;
            padding: 6px 10px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
        }

        .legend-title {
            font-size: 11px;
            font-weight: bold;
            margin-bottom: 4px;
            color: #334155;
        }

        .legend-items {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            font-size: 11px;
        }

        .legend-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        /* =========================================
       IMPRESSÃO (CTRL + P)
       ========================================= */
        @media print {
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            body {
                margin: 0;
                background: #fff;
            }

            .actions-bar {
                display: none !important;
            }

            .page-summary {
                max-width: 100%;
                border: none;
                page-break-after: always;
                break-after: page;
            }

            .page-calendar {
                max-width: 100% !important;
                width: 100% !important;
                margin: 0 !important;
                border: none !important;
                padding: 0 !important;
                page-break-before: always;
                break-before: page;
                page-break-after: avoid;
                break-after: avoid;
                zoom: 0.94;
            }

            .calendar-header-title {
                margin-bottom: 5px !important;
                padding-bottom: 4px !important;
            }

            .calendar-header-title h2 {
                font-size: 14px !important;
            }

            .calendar-grid {
                gap: 3px !important;
            }

            .weekday-box {
                padding: 3px !important;
                font-size: 10px !important;
            }

            .day-cell {
                min-height: 52px !important;
                height: auto !important;
                padding: 3px !important;
                page-break-inside: avoid;
                break-inside: avoid;
            }

            .day-number {
                font-size: 9px !important;
                margin-bottom: 2px !important;
            }

            .evt-badge {
                font-size: 8.5px !important;
                padding: 1px 3.5px !important;
                line-height: 1.1 !important;
            }

            .legend-box {
                margin-top: 6px !important;
                padding: 5px 8px !important;
                page-break-inside: avoid;
                break-inside: avoid;
            }

            .legend-title,
            .legend-items {
                font-size: 10px !important;
            }

            @page {
                size: A4 landscape;
                margin: 6mm;
            }
        }
    </style>
</head>

<body>

    <div class="actions-bar">
        <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir / Salvar PDF</button>
        <button type="button" class="btn" onclick="window.close()">Fechar</button>
    </div>

    {{-- PÁGINA 1: RESUMO POR COLABORADOR --}}
    <div class="page-summary">
        <table class="summary-table">
            <thead>
                <tr>
                    <th colspan="3" style="padding: 0;">
                        <div class="report-top-header">
                            <div>
                                @if (!empty($appOptions['logo']) && file_exists(public_path($appOptions['logo'])))
                                    <img src="{{ asset($appOptions['logo']) }}" alt="Logo {{ config('app.name') }}"
                                        class="report-logo">
                                @endif
                            </div>
                            <h1 class="report-title">
                                Escala de {{ $carbonDate->translatedFormat('F') }} de {{ $carbonDate->format('Y') }}
                            </h1>
                            <div style="width: 80px;"></div>
                        </div>
                    </th>
                </tr>
                <tr>
                    <th colspan="3" class="report-sub-row">
                        {{ $appOptions['enterprise'] ?? config('app.name') ?? '' }} 
                    </th>
                </tr>
                <tr>
                    <th colspan="3" class="report-custom-header">
                        {!! nl2br(e($appOptions['scale_report_header'] ?? '')) !!}
                    </th>
                </tr>
            </thead>
            <tbody>
                @forelse ($reportRows as $row)
                    <tr>
                        <td class="col-name">{{ $row['name'] }}</td>
                        <td class="col-details">{!! $row['summary'] !!}</td>
                        <td class="col-total">Total de folgas: {{ $row['total_day_off'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 24px; color: #666;">
                            Nenhum registro encontrado para {{ $carbonDate->format('m/Y') }}.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- PÁGINA 2: CALENDÁRIO MENSAL COM CORES E LEGENDA --}}
    <div class="page-calendar">
        <div class="calendar-header-title">
            <h2>Calendário de Escalas — {{ $carbonDate->translatedFormat('F') }} de {{ $carbonDate->format('Y') }}
            </h2>
            <span style="font-size: 12px; color: #64748b;">Visão Mensal</span>
        </div>

        <div class="calendar-grid" style="margin-bottom: 6px;">
            <div class="weekday-box sunday">Dom</div>
            <div class="weekday-box">Seg</div>
            <div class="weekday-box">Ter</div>
            <div class="weekday-box">Qua</div>
            <div class="weekday-box">Qui</div>
            <div class="weekday-box">Sex</div>
            <div class="weekday-box">Sáb</div>
        </div>

        <div class="calendar-grid">
            @foreach ($daysList as $dt)
                @php
                    $isCurrentMonth = $dt->month == $startOfMonth->month;
                    $dateKey = $dt->format('Y-m-d');
                @endphp
                <div class="day-cell {{ !$isCurrentMonth ? 'other-month' : '' }}">
                    <div class="day-number">{{ $dt->format('d/m') }}</div>
                    <div class="day-events">
                        @php
                            $ignoredTypesForAllOff = ['medical_leave', 'vacation', 'maternity_leave'];
                            $eligibleCount = 0;
                            $dayOffItems = [];
                            $otherEventItems = [];

                            foreach ($collaborators as $colaborador) {
                                $schedule = $schedulesMap[$colaborador->id][$dateKey] ?? null;
                                $type = $schedule->type ?? null;
                                $fullName = trim($colaborador->name ?? $colaborador->nome);
                                $firstName = explode(' ', $fullName)[0];

                                if (!$type || !in_array($type, $ignoredTypesForAllOff)) {
                                    $eligibleCount++;
                                }

                                if ($type === 'day_off') {
                                    $dayOffItems[] = [
                                        'first_name' => $firstName,
                                        'full_name' => $fullName,
                                    ];
                                } elseif (
                                    $type &&
                                    in_array($type, ['medical_leave', 'vacation', 'maternity_leave', 'lack', 'holiday'])
                                ) {
                                    $otherEventItems[] = [
                                        'type' => $type,
                                        'first_name' => $firstName,
                                        'full_name' => $fullName,
                                    ];
                                }
                            }

                            $isAllEligibleOnDayOff = $eligibleCount > 0 && count($dayOffItems) === $eligibleCount;
                        @endphp

                        @if ($isAllEligibleOnDayOff)
                            <span class="evt-badge evt-day_off" style="width: 100%; text-align: center;"
                                title="Todos os colaboradores elegíveis estão de folga">
                                Todos de folga
                            </span>
                        @else
                            @foreach ($dayOffItems as $item)
                                <span class="evt-badge evt-day_off" title="{{ $item['full_name'] }}">
                                    {{ $item['first_name'] }}
                                </span>
                            @endforeach
                        @endif

                        @foreach ($otherEventItems as $event)
                            <span class="evt-badge evt-{{ $event['type'] }}" title="{{ $event['full_name'] }}">
                                {{ $event['first_name'] }}
                            </span>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        {{-- MENU INFORMATIVO DE CORES --}}
        <div class="legend-box">
            <div class="legend-title">Legenda de Cores do Calendário:</div>
            <div class="legend-items">
                <div class="legend-item">
                    <span class="evt-badge evt-day_off">Folga</span>
                </div>
                <div class="legend-item">
                    <span class="evt-badge evt-medical_leave">Atestado / Licença Médica</span>
                </div>
                <div class="legend-item">
                    <span class="evt-badge evt-vacation">Férias</span>
                </div>
                <div class="legend-item">
                    <span class="evt-badge evt-maternity_leave">Licença</span>
                </div>
                <div class="legend-item">
                    <span class="evt-badge evt-lack">Falta</span>
                </div>
                <div class="legend-item">
                    <span class="evt-badge evt-holiday">Feriado</span>
                </div>
            </div>
        </div>
    </div>

</body>

</html>
