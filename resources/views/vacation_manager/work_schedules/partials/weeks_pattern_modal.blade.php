<div class="modal fade vm-modal" id="weeksPatternModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="{{ route('vacation_manager.work_schedules.apply_weeks') }}" method="POST" class="w-100">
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

                    <div class="mb-3">
                        <label for="week_collaborators" class="form-label fw-semibold">Colaboradores (um ou
                            múltiplos)</label>
                        <select id="week_collaborators" name="collaborator_ids[]" class="form-select" multiple
                            size="5" required>
                            @foreach ($colaboradores as $collab)
                                <option value="{{ $collab->id }}">
                                    {{ $collab->name ?? $collab->nome }} ({{ $collab->work_scale }})
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Segure Ctrl (ou Cmd) para selecionar mais de um colaborador.</div>
                    </div>

                    <div class="row g-3">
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
