<style>
    .collab-picker-box {
        border: 1px solid #dee2e6;
        border-radius: 0.5rem;
        background-color: #fff;
        overflow: hidden;
    }

    .collab-picker-header {
        background-color: #f8f9fa;
        padding: 0.55rem 0.75rem;
        border-bottom: 1px solid #dee2e6;
    }

    .collab-picker-list {
        max-height: 220px;
        overflow-y: auto;
        padding: 0.35rem;
    }

    .collab-picker-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0.45rem 0.65rem;
        border-radius: 0.4rem;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease;
        border: 1px solid transparent;
        margin-bottom: 0.2rem;
        user-select: none;
    }

    .collab-picker-item:hover {
        background-color: #f1f5f9;
    }

    .collab-picker-item.is-selected {
        background-color: #ecfdf5;
        border-color: #86efac;
    }

    .collab-avatar {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background-color: #e2e8f0;
        color: #334155;
        font-size: 0.72rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .collab-picker-item.is-selected .collab-avatar {
        background-color: #16a34a;
        color: #fff;
    }
</style>

<div class="modal fade vm-modal" id="weeksPatternModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="{{ route('vacation_manager.work_schedules.apply_weeks') }}" method="POST" class="w-100"
            id="weeksPatternForm">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-calendar2-week me-2"></i> Aplicar Folgas por Semanas (Pares / Ímpares)
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="week_start_date" class="form-label fw-semibold">Data semana inicial</label>
                            <input type="date" id="week_start_date" name="start_date" class="form-control"
                                value="{{ $startOfMonth->format('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label for="week_end_date" class="form-label fw-semibold">Data semana final</label>
                            <input type="date" id="week_end_date" name="end_date" class="form-control"
                                value="{{ $startOfMonth->copy()->endOfMonth()->format('Y-m-d') }}" required>
                        </div>
                    </div>

                    <!-- Seletor Moderno de Colaboradores -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold mb-0">
                                Colaboradores
                                <span class="badge bg-success ms-1" id="selectedCollabCount">0 selecionados</span>
                            </label>
                            <div class="btn-group btn-group-sm" role="group">
                                <button type="button" class="btn btn-outline-secondary py-0 px-2"
                                    id="btnSelectAllCollabs" style="font-size: 0.75rem;">
                                    Selecionar todos
                                </button>
                                <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btnClearCollabs"
                                    style="font-size: 0.75rem;">
                                    Limpar
                                </button>
                            </div>
                        </div>

                        <div class="collab-picker-box">
                            <div class="collab-picker-header">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted">
                                        <i class="bi bi-search"></i>
                                    </span>
                                    <input type="text" id="collabSearchInput"
                                        class="form-control border-start-0 shadow-none"
                                        placeholder="Filtrar colaborador pelo nome ou escala (ex: 5x2, 6x1)...">
                                </div>
                            </div>

                            <div class="collab-picker-list" id="collabPickerList">
                                @foreach ($colaboradores as $collab)
                                    @php
                                        $collabName = $collab->name ?? $collab->nome;
                                        $parts = preg_split('/\s+/', trim($collabName));
                                        $initials = mb_strtoupper(
                                            mb_substr($parts[0] ?? '', 0, 1) .
                                                mb_substr($parts[1] ?? ($parts[0] ?? ''), 0, 1),
                                        );
                                    @endphp
                                    <label class="collab-picker-item"
                                        data-search="{{ mb_strtolower($collabName . ' ' . $collab->work_scale) }}">
                                        <div class="d-flex align-items-center gap-2 text-truncate">
                                            <input type="checkbox" class="form-check-input m-0 collab-checkbox"
                                                name="collaborator_ids[]" value="{{ $collab->id }}">
                                            <span class="collab-avatar">{{ $initials }}</span>
                                            <span class="fw-medium text-dark text-truncate" style="font-size: 0.85rem;">
                                                {{ $collabName }}
                                            </span>
                                        </div>
                                        <span class="badge bg-secondary-subtle text-secondary border"
                                            style="font-size: 0.68rem;">
                                            {{ $collab->scale_group }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div class="text-danger small mt-1 d-none" id="collabValidationMsg">
                            Selecione pelo menos um colaborador.
                        </div>
                    </div>

                    <div class="row g-3">
                        <!-- Semanas ímpares -->
                        <div class="col-md-6">
                            <div class="border rounded p-3 bg-light h-100">
                                <label class="form-label fw-bold d-block mb-2">Semanas ímpares</label>
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="odd_week_action" id="odd_sat"
                                        value="saturday">
                                    <label class="form-check-label" for="odd_sat">Folga os sábados</label>
                                </div>
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="odd_week_action" id="odd_mid"
                                        value="midweek">
                                    <label class="form-check-label" for="odd_mid">Folga meio de semana</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="odd_week_action" id="odd_none"
                                        value="none" checked>
                                    <label class="form-check-label" for="odd_none">Não lançar</label>
                                </div>
                            </div>
                        </div>
                        <!-- Semanas pares -->
                        <div class="col-md-6">
                            <div class="border rounded p-3 bg-light h-100">
                                <label class="form-label fw-bold d-block mb-2">Semanas pares</label>
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="even_week_action"
                                        id="even_sat" value="saturday">
                                    <label class="form-check-label" for="even_sat">Folga os sábados</label>
                                </div>
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="even_week_action"
                                        id="even_mid" value="midweek">
                                    <label class="form-check-label" for="even_mid">Folga meio de semana</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="even_week_action"
                                        id="even_none" value="none" checked>
                                    <label class="form-check-label" for="even_none">Não lançar</label>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        <i class="bi bi-x-circle me-1"></i> Cancelar
                    </button>
                    <button type="submit" class="btn dcm-btn-primary">
                        <i class="bi bi-check-lg me-1"></i> Aplicar na Escala
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('collabSearchInput');
        const listContainer = document.getElementById('collabPickerList');
        const countBadge = document.getElementById('selectedCollabCount');
        const btnSelectAll = document.getElementById('btnSelectAllCollabs');
        const btnClear = document.getElementById('btnClearCollabs');
        const form = document.getElementById('weeksPatternForm');
        const validationMsg = document.getElementById('collabValidationMsg');

        if (!listContainer) return;

        function updateSelectedUI() {
            const checkboxes = listContainer.querySelectorAll('.collab-checkbox');
            let count = 0;

            checkboxes.forEach(cb => {
                const item = cb.closest('.collab-picker-item');
                if (cb.checked) {
                    count++;
                    item.classList.add('is-selected');
                } else {
                    item.classList.remove('is-selected');
                }
            });

            countBadge.textContent = count === 1 ? '1 selecionado' : `${count} selecionados`;
            if (count > 0 && validationMsg) {
                validationMsg.classList.add('d-none');
            }
        }

        listContainer.addEventListener('change', function(e) {
            if (e.target.classList.contains('collab-checkbox')) {
                updateSelectedUI();
            }
        });

        if (searchInput) {
            searchInput.addEventListener('input', function() {
                const term = this.value.trim().toLowerCase();
                listContainer.querySelectorAll('.collab-picker-item').forEach(item => {
                    const text = item.dataset.search || '';
                    item.style.display = text.includes(term) ? 'flex' : 'none';
                });
            });
        }

        if (btnSelectAll) {
            btnSelectAll.addEventListener('click', function() {
                listContainer.querySelectorAll('.collab-picker-item').forEach(item => {
                    if (item.style.display !== 'none') {
                        const cb = item.querySelector('.collab-checkbox');
                        if (cb) cb.checked = true;
                    }
                });
                updateSelectedUI();
            });
        }

        if (btnClear) {
            btnClear.addEventListener('click', function() {
                listContainer.querySelectorAll('.collab-checkbox').forEach(cb => {
                    cb.checked = false;
                });
                updateSelectedUI();
            });
        }

        if (form) {
            form.addEventListener('submit', function(e) {
                const anyChecked = listContainer.querySelectorAll('.collab-checkbox:checked').length >
                    0;
                if (!anyChecked) {
                    e.preventDefault();
                    validationMsg.classList.remove('d-none');
                }
            });
        }
    });
</script>
