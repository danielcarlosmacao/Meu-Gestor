@extends('layouts.header')

@section('title', 'Gerenciamento de Feriados')

@section('content')
    <div class="container-fluid px-4 py-4">
        <!-- Cabeçalho e Botão Novo -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h1 class="h3 mb-0 text-gray-800">Feriados</h1>
                <p class="text-muted mb-0">Cadastre feriados recorrentes ou datas específicas para aplicação automática nas
                    escalas.</p>
            </div>
            @can('collaborators.workschedule.edit')
                <button type="button" class="btn dcm-btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addHolidayModal">
                    <i class="bi bi-plus-lg me-1"></i> Novo Feriado
                </button>
            @endcan
        </div>

        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <!-- Tabela de Feriados -->
        <div class="card shadow-sm border-0">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Descrição / Nome</th>
                                <th>Data</th>
                                <th>Recorrência</th>
                                <th>Visibilidade</th>
                                <th class="text-end pe-3">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($holidays as $holiday)
                                @php
                                    $carbonDate = \Carbon\Carbon::parse($holiday->date);
                                    $isAppellant = $holiday->type === 'appellant';
                                    $formattedDate = $isAppellant
                                        ? $carbonDate->format('d/m')
                                        : $carbonDate->format('d/m/Y');
                                    $holidayName =
                                        $holiday->name ?? ($holiday->title ?? ($holiday->description ?? 'Feriado'));
                                @endphp
                                <tr>
                                    <td class="ps-3 fw-medium">
                                        {{ $holidayName }}
                                    </td>
                                    <td>{{ $formattedDate }}</td>
                                    <td>
                                        @if ($isAppellant)
                                            <span
                                                class="badge bg-primary-subtle text-primary border border-primary-subtle">Recorrente
                                                (Anual)
                                            </span>
                                        @else
                                            <span
                                                class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Data
                                                Única</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($holiday->visible === 'yes')
                                            <span
                                                class="badge bg-success-subtle text-success border border-success-subtle">Visível</span>
                                        @else
                                            <span
                                                class="badge bg-danger-subtle text-danger border border-danger-subtle">Oculto</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-3">
                                        @can('collaborators.workschedule.edit')
                                            <div class="d-inline-flex gap-1">
                                                <button type="button" class="btn btn-outline-warning btn-sm btn-edit-holiday"
                                                    data-bs-toggle="modal" data-bs-target="#editHolidayModal"
                                                    data-id="{{ $holiday->id }}"
                                                    data-action="{{ route('vacation_manager.holidays.update', $holiday->id) }}"
                                                    data-name="{{ $holidayName }}"
                                                    data-date="{{ $carbonDate->format('Y-m-d') }}"
                                                    data-type="{{ $holiday->type }}"
                                                    data-visible="{{ $holiday->visible ?? 'yes' }}" title="Editar">
                                                    <i class="bi bi-pencil"></i>
                                                </button>

                                                <form action="{{ route('vacation_manager.holidays.destroy', $holiday->id) }}"
                                                    method="POST" class="d-inline"
                                                    onsubmit="return confirm('Deseja realmente excluir este feriado?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-outline-danger btn-sm"
                                                        title="Excluir">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        Nenhum feriado cadastrado.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Adição de Feriado -->
    <div class="modal fade" id="addHolidayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('vacation_manager.holidays.store') }}" method="POST" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-calendar-event me-2"></i> Adicionar Feriado</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Nome do Feriado -->
                    <div class="mb-3">
                        <label for="name" class="form-label fw-semibold">Nome do Feriado</label>
                        <input type="text" name="name" id="name" class="form-control"
                            value="{{ !old('editing_holiday_id') ? old('name') : '' }}"
                            placeholder="Ex: Natal, Independência, Carnaval..." required>
                    </div>

                    <!-- Data -->
                    <div class="mb-3">
                        <label for="date" class="form-label fw-semibold">Data</label>
                        <input type="date" name="date" id="date" class="form-control"
                            value="{{ !old('editing_holiday_id') ? old('date') : '' }}" required>
                    </div>

                    <!-- Tipo de Recorrência -->
                    <div class="mb-3">
                        <label for="type" class="form-label fw-semibold">Tipo</label>
                        @php $addType = !old('editing_holiday_id') ? old('type', 'appellant') : 'appellant'; @endphp
                        <select name="type" id="type" class="form-select" required>
                            <option value="appellant" {{ $addType === 'appellant' ? 'selected' : '' }}>
                                Recorrente (Repete todos os anos no mesmo dia/mês)
                            </option>
                            <option value="unique" {{ $addType === 'unique' ? 'selected' : '' }}>
                                Único (Apenas no ano selecionado)
                            </option>
                        </select>
                        <div class="form-text">Para feriados móveis como Carnaval ou Sexta-feira Santa, utilize "Único".
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="visible" class="form-label fw-semibold">Visibilidade</label>
                        @php $addVisible = !old('editing_holiday_id') ? old('visible', 'yes') : 'yes'; @endphp
                        <select name="visible" id="visible" class="form-select" required>
                            <option value="yes" {{ $addVisible === 'yes' ? 'selected' : '' }}>Visível</option>
                            <option value="no" {{ $addVisible === 'no' ? 'selected' : '' }}>Oculto</option>
                        </select>
                        <div class="form-text">Escolha se o feriado deve ser visivel para o colaborador na escala de
                            trabalho.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn dcm-btn-primary"><i class="bi bi-check-lg me-1"></i> Salvar
                        Feriado</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal de Edição de Feriado -->
    <div class="modal fade" id="editHolidayModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="editHolidayForm" action="" method="POST" class="modal-content">
                @csrf
                @method('PUT')
                <input type="hidden" name="editing_holiday_id" id="editingHolidayId"
                    value="{{ old('editing_holiday_id') }}">

                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil-square me-2"></i> Editar Feriado</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Nome do Feriado -->
                    <div class="mb-3">
                        <label for="edit_name" class="form-label fw-semibold">Nome do Feriado</label>
                        <input type="text" name="name" id="edit_name" class="form-control"
                            value="{{ old('editing_holiday_id') ? old('name') : '' }}"
                            placeholder="Ex: Natal, Independência, Carnaval..." required>
                    </div>

                    <!-- Data -->
                    <div class="mb-3">
                        <label for="edit_date" class="form-label fw-semibold">Data</label>
                        <input type="date" name="date" id="edit_date" class="form-control"
                            value="{{ old('editing_holiday_id') ? old('date') : '' }}" required>
                    </div>

                    <!-- Tipo de Recorrência -->
                    <div class="mb-3">
                        <label for="edit_type" class="form-label fw-semibold">Tipo</label>
                        @php $editType = old('editing_holiday_id') ? old('type', 'appellant') : 'appellant'; @endphp
                        <select name="type" id="edit_type" class="form-select" required>
                            <option value="appellant" {{ $editType === 'appellant' ? 'selected' : '' }}>
                                Recorrente (Repete todos os anos no mesmo dia/mês)
                            </option>
                            <option value="unique" {{ $editType === 'unique' ? 'selected' : '' }}>
                                Único (Apenas no ano selecionado)
                            </option>
                        </select>
                        <div class="form-text">Para feriados móveis como Carnaval ou Sexta-feira Santa, utilize "Único".
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="edit_visible" class="form-label fw-semibold">Visibilidade</label>
                        @php $editVisible = old('editing_holiday_id') ? old('visible', 'yes') : 'yes'; @endphp
                        <select name="visible" id="edit_visible" class="form-select" required>
                            <option value="yes" {{ $editVisible === 'yes' ? 'selected' : '' }}>Visível</option>
                            <option value="no" {{ $editVisible === 'no' ? 'selected' : '' }}>Oculto</option>
                        </select>
                        <div class="form-text">Escolha se o feriado deve ser visivel para o colaborador na escala de
                            trabalho.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn dcm-btn-primary"><i class="bi bi-check-lg me-1"></i> Atualizar
                        Feriado</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const editForm = document.getElementById('editHolidayForm');
            const editingIdInput = document.getElementById('editingHolidayId');
            const editName = document.getElementById('edit_name');
            const editDate = document.getElementById('edit_date');
            const editType = document.getElementById('edit_type');
            const editVisible = document.getElementById('edit_visible');

            document.querySelectorAll('.btn-edit-holiday').forEach(function(button) {
                button.addEventListener('click', function() {
                    if (editForm && this.dataset.action) {
                        editForm.action = this.dataset.action;
                    }
                    if (editingIdInput) {
                        editingIdInput.value = this.dataset.id || '';
                    }
                    if (editName) {
                        editName.value = this.dataset.name || '';
                    }
                    if (editDate) {
                        editDate.value = this.dataset.date || '';
                    }
                    if (editType) {
                        editType.value = this.dataset.type || 'appellant';
                    }
                    if (editVisible) {
                        editVisible.value = this.dataset.visible || 'yes';
                    }
                });
            });

            @if ($errors->any())
                const editingId = @json(old('editing_holiday_id'));
                if (editingId) {
                    const updateUrlTemplate = @json(route('vacation_manager.holidays.update', ['holiday' => '__ID__']));
                    if (editForm) {
                        editForm.action = updateUrlTemplate.replace('__ID__', String(editingId));
                    }
                    const editModalEl = document.getElementById('editHolidayModal');
                    if (editModalEl && typeof bootstrap !== 'undefined') {
                        new bootstrap.Modal(editModalEl).show();
                    }
                } else {
                    const addModalEl = document.getElementById('addHolidayModal');
                    if (addModalEl && typeof bootstrap !== 'undefined') {
                        new bootstrap.Modal(addModalEl).show();
                    }
                }
            @endif
        });
    </script>
@endpush
