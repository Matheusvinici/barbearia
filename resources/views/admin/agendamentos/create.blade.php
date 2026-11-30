@extends('layouts.app')

@section('title', 'Novo Agendamento')

@php
    $slug = request()->route('barbearia')?->slug;
    $indexUrl = $slug ? route('tenant.admin.agendamentos.index', $slug) : route('admin.agendamentos.index');
    $storeUrl = $slug ? route('tenant.admin.agendamentos.store', $slug) : route('admin.agendamentos.store');
    $horariosUrl = $slug ? route('tenant.admin.agendamentos.horarios', $slug) : route('admin.agendamentos.horarios');
    $__tenantAg = request()->route('barbearia');
    $agLivewireBarbeariaId = $__tenantAg?->id;
    $agLivewireTenantIds = $__tenantAg?->tenantTreeIds() ?? [];
    // Unidade logada vem pré-selecionada
    $barbeariaSelecionada = old('barbearia_id', $__tenantAg?->id);
@endphp

@section('breadcrumb')
<svg class="icon icon-sm"><use href="#i-home"/></svg>
<span class="sep">/</span>
<a href="{{ $indexUrl }}" style="color:inherit;text-decoration:none;">Agendamentos</a>
<span class="sep">/</span>
<span class="current">Novo</span>
@endsection

@section('subtitle')
<span class="live-dot"></span>
<span>Criando novo agendamento</span>
@endsection

@section('topbar-actions')
<a href="{{ $indexUrl }}" class="btn-ghost-c">
    <svg class="icon icon-sm"><use href="#i-arrow-left"/></svg>
    Voltar
</a>
<button type="submit" form="formNovoAgendamento" class="btn-primary-c">
    <svg class="icon icon-sm"><use href="#i-plus"/></svg>
    Salvar Agendamento
</button>
@endsection

@push('styles')
<style>
.icon { width: 22px; height: 22px; display: inline-flex; flex-shrink: 0; }
.icon-sm { width: 18px; height: 18px; }
.btn-ghost-c { height: 44px; padding: 0 16px; border-radius: 12px; background: transparent; color: var(--text-muted); border: 1px solid var(--border-strong); font-weight: 600; font-size: 13.5px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; transition: all 180ms; font-family: inherit; text-decoration: none; white-space: nowrap; }
.btn-ghost-c:hover { color: var(--text); border-color: var(--accent); background: var(--accent-glow); }
.btn-primary-c { height: 44px; padding: 0 18px; border-radius: 12px; background: var(--accent); color: #0d0d12; border: none; font-weight: 700; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; transition: all 180ms; box-shadow: 0 8px 22px -8px var(--accent-glow); font-family: inherit; text-decoration: none; white-space: nowrap; }
.btn-primary-c:hover { background: var(--accent-hover); color: #0d0d12; }
.panel { background: var(--card-solid); border: 1px solid var(--border); border-radius: 24px; overflow: hidden; }
.panel-header { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 14px; }
.panel-title-icon { width: 40px; height: 40px; border-radius: 11px; background: var(--accent-glow); color: var(--accent); display: grid; place-items: center; }
.panel-title { font-size: 1.1rem; font-weight: 700; margin: 0; }
.panel-subtitle { font-size: 0.8rem; color: var(--text-muted); margin-top: 2px; }
.panel-body { padding: 1.5rem; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.form-group { display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.form-group.full { grid-column: 1 / -1; }
.form-label { font-size: 12.5px; font-weight: 600; }
.live-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--success); box-shadow: 0 0 0 4px var(--success-bg); animation: pulse-dot 2s infinite; display: inline-block; }
@keyframes pulse-dot { 0%,100% { opacity: 1; } 50% { opacity: 0.4; } }
@media (max-width: 768px) {
  .form-grid { grid-template-columns: 1fr; }
  .panel-body { padding: 1rem; }
  .btn-primary-c, .btn-ghost-c { width: 100%; justify-content: center; }
}
</style>
@endpush

@section('content')
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <defs>
        <symbol id="i-home" viewBox="0 0 24 24" fill="none"><path d="M9.02 2.84L4.04 6.74c-.68.54-1.17 1.71-1.17 2.58v7.04c0 1.83 1.49 3.34 3.32 3.34h11.62c1.83 0 3.32-1.49 3.32-3.33V9.4c0-.93-.53-2.07-1.23-2.6l-5.71-4.04c-1.01-.72-2.55-.69-3.54.06z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 17.5v-3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></symbol>
        <symbol id="i-plus" viewBox="0 0 24 24" fill="none"><path d="M6 12h12M12 6v12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
        <symbol id="i-arrow-left" viewBox="0 0 24 24" fill="none"><path d="M19 12H5M11 18l-6-6 6-6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-calendar" viewBox="0 0 24 24" fill="none"><path d="M8 2v3M16 2v3M3.5 9.09h17M22 19c0 .75-.21 1.46-.58 2.06a3.42 3.42 0 0 1-2.91 1.64H5.49C3.26 22.7 1.7 21.07 1.7 19V8.06c0-2.13 1.56-3.79 3.79-3.79h13.02c2.13 0 3.79 1.66 3.79 3.79V16" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></symbol>
    </defs>
</svg>

<section class="panel">
    <div class="panel-header">
        <div class="panel-title-icon"><svg class="icon"><use href="#i-calendar"/></svg></div>
        <div>
            <h2 class="panel-title">Novo Agendamento</h2>
            <div class="panel-subtitle">Preencha os dados abaixo — layout otimizado para celular</div>
        </div>
    </div>
    <div class="panel-body">
        @if($errors->any())
            <div class="alert alert-danger py-2 mb-3">
                <ul class="mb-0 small">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ $storeUrl }}" method="POST" id="formNovoAgendamento">
            @csrf
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label">Barbearia *</label>
                    <select name="barbearia_id" class="form-control" id="barbeariaSelect" required>
                        @if($barbearias->count() === 1)
                            @foreach($barbearias as $b)
                            <option value="{{ $b->id }}" selected>{{ $b->nome }}</option>
                            @endforeach
                        @else
                            <option value="">Selecione...</option>
                            @foreach($barbearias as $b)
                            <option value="{{ $b->id }}" {{ (string)$barbeariaSelecionada === (string)$b->id ? 'selected' : '' }}>{{ $b->nome }}</option>
                            @endforeach
                        @endif
                    </select>
                    @if($__tenantAg)
                    <small class="text-muted">Unidade logada: {{ $__tenantAg->nome }}</small>
                    @endif
                </div>
                <div class="form-group">
                    <label class="form-label">Data *</label>
                    <input type="date" name="data" class="form-control" id="dataAgendamento" value="{{ old('data', request('data', now()->format('Y-m-d'))) }}" required>
                </div>

                <div class="form-group full">
                    <label class="form-label">Cliente <span class="text-muted" style="font-weight:normal">(busque por nome ou telefone)</span></label>
                    @livewire('admin.buscar-cliente', ['barbearia_id' => $agLivewireBarbeariaId, 'tenantIds' => $agLivewireTenantIds])
                    <small class="text-muted" id="novoClienteHint">Se não encontrar, preencha abaixo para criar novo cliente.</small>
                </div>

                <div class="form-group" id="fieldNomeManual">
                    <label class="form-label">Nome do cliente (novo)</label>
                    <input type="text" name="cliente_nome_manual" id="clienteNomeManual" class="form-control" placeholder="Ex: João Silva" value="{{ old('cliente_nome_manual') }}">
                </div>
                <div class="form-group" id="fieldTelManual">
                    <label class="form-label">Telefone (opcional)</label>
                    <input type="tel" name="cliente_telefone_manual" id="clienteTelefoneManual" class="form-control" placeholder="(00) 00000-0000" value="{{ old('cliente_telefone_manual') }}">
                </div>

                <div class="form-group" id="fieldNascManual">
                    <label class="form-label">Data de nascimento <span class="text-muted" style="font-weight:normal">(opcional — novo cliente)</span></label>
                    <input type="date" name="cliente_data_nascimento" id="clienteDataNascimento" class="form-control" value="{{ old('cliente_data_nascimento') }}" max="{{ date('Y-m-d') }}">
                </div>
                <div class="form-group">
                    <label class="form-label">Barbeiro *</label>
                    <select name="barbeiro_id" class="form-control" id="barbeiroSelect" required>
                        <option value="">Selecione...</option>
                        @foreach($barbeiros as $b)
                        <option value="{{ $b->id }}" {{ old('barbeiro_id') == $b->id ? 'selected' : '' }}>{{ $b->nome }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group full">
                    <label class="form-label">Horário *</label>
                    <select name="hora_inicio" class="form-control" id="horarioSelect" required>
                        <option value="">Selecione barbeiro e data primeiro</option>
                    </select>
                    <small class="text-muted" id="horarioHelp">Mesma disponibilidade do agendamento do cliente + bloqueios.</small>
                </div>

                <div class="form-group full">
                    <div class="border rounded p-3" style="background:var(--bg-input)">
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" id="encaixeFlag" name="encaixe" value="1" {{ old('encaixe') ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="encaixeFlag">🔀 Encaixe (cliente entrou entre horários)</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" id="permitirPassado" value="1">
                            <label class="form-check-label fw-semibold" for="permitirPassado">⏪ Permitir horários já passados</label>
                        </div>
                        <div class="mt-2" id="horaFimEncaixeWrap" style="display:none">
                            <label class="form-label small mb-1">Fim do encaixe (opcional)</label>
                            <input type="time" name="hora_fim_manual" id="horaFimEncaixe" class="form-control" style="max-width:180px" value="{{ old('hora_fim_manual') }}">
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Serviços *</label>
                    <div class="border rounded p-2" style="max-height:220px;overflow-y:auto" id="servicosList">
                        @foreach($servicos as $s)
                        <div class="form-check">
                            <input class="form-check-input servico-check" type="checkbox" name="servico_ids[]" value="{{ $s->id }}" id="servico{{ $s->id }}" {{ in_array($s->id, old('servico_ids', [])) ? 'checked' : '' }}>
                            <label class="form-check-label small" for="servico{{ $s->id }}">{{ $s->nome }} - R$ {{ number_format($s->preco, 2, ',', '.') }} <small class="text-muted">({{ $s->duracao_minutos }}min)</small></label>
                        </div>
                        @endforeach
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Forma de Pagamento</label>
                    <select name="forma_pagamento" id="formaPagamentoSelect" class="form-control">
                        <option value="">Selecione...</option>
                        @foreach(['Dinheiro','Cartão de Crédito','Cartão de Débito','Pix','Boleto','Plano'] as $fp)
                        <option value="{{ $fp }}" {{ old('forma_pagamento') == $fp ? 'selected' : '' }}>{{ $fp }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">Se plano dentro da cota, não gera cobrança extra.</small>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="usar_plano" value="1" id="usarPlano" {{ old('usar_plano') ? 'checked' : '' }}>
                        <label class="form-check-label" for="usarPlano">Usar cota do plano</label>
                    </div>
                    <input type="hidden" name="cliente_plano_id" id="clientePlanoIdInput" value="{{ old('cliente_plano_id') }}">
                </div>

                <div class="form-group full">
                    <label class="form-label">Observações</label>
                    <textarea name="observacoes" class="form-control" rows="2">{{ old('observacoes') }}</textarea>
                </div>
            </div>

            <div class="form-actions" style="display:flex;gap:10px;justify-content:flex-end;margin-top:20px;flex-wrap:wrap;">
                <a href="{{ $indexUrl }}" class="btn-ghost-c">Cancelar</a>
                <button type="submit" class="btn-primary-c">Salvar Agendamento</button>
            </div>
        </form>
    </div>
</section>
@endsection

@push('scripts')
<script>
const horariosUrl = '{{ $horariosUrl }}';
function getServicosSelecionados() {
    const vals = [];
    document.querySelectorAll('.servico-check:checked').forEach(el => vals.push(el.value));
    return vals;
}
function carregarHorarios() {
    const barbeiroId = document.getElementById('barbeiroSelect')?.value;
    const data = document.getElementById('dataAgendamento')?.value;
    const select = document.getElementById('horarioSelect');
    if (!barbeiroId || !data) {
        if (select) select.innerHTML = '<option value="">Selecione barbeiro e data primeiro</option>';
        return;
    }
    if (select) select.innerHTML = '<option value="">Carregando...</option>';
    const servicos = getServicosSelecionados();
    const encaixe = document.getElementById('encaixeFlag')?.checked || false;
    const permitirPassado = document.getElementById('permitirPassado')?.checked || false;
    const qs = new URLSearchParams();
    qs.set('barbeiro_id', barbeiroId);
    qs.set('data', data);
    servicos.forEach(id => qs.append('servico_ids[]', id));
    if (encaixe) qs.set('encaixe', 1);
    if (permitirPassado) qs.set('permitir_passado', 1);
    fetch(horariosUrl + '?' + qs.toString(), { headers: { 'Accept': 'application/json' } })
        .then(r => r.json())
        .then(res => {
            if (!Array.isArray(res)) res = [];
            if (res.length === 0) {
                select.innerHTML = '<option value="">Nenhum horário disponível</option>';
                document.getElementById('horarioHelp').textContent = 'Nenhum horário para este barbeiro no dia selecionado.';
                document.getElementById('horarioHelp').style.color = 'var(--danger)';
            } else {
                const old = '{{ old('hora_inicio') }}';
                select.innerHTML = '<option value="">Selecione...</option>';
                res.forEach(function(h) {
                    const opt = document.createElement('option');
                    opt.value = h; opt.textContent = h;
                    if (old && old === h) opt.selected = true;
                    select.appendChild(opt);
                });
                document.getElementById('horarioHelp').style.color = 'var(--text-muted)';
            }
        })
        .catch(() => { select.innerHTML = '<option value="">Erro ao carregar horários</option>'; });
}
document.getElementById('barbeiroSelect')?.addEventListener('change', carregarHorarios);
document.getElementById('dataAgendamento')?.addEventListener('change', carregarHorarios);
document.querySelectorAll('.servico-check').forEach(el => el.addEventListener('change', carregarHorarios));
document.getElementById('encaixeFlag')?.addEventListener('change', function() {
    document.getElementById('horaFimEncaixeWrap').style.display = this.checked ? 'block' : 'none';
    carregarHorarios();
});
document.getElementById('permitirPassado')?.addEventListener('change', carregarHorarios);
function toggleNovoClienteFields(temCliente) {
    ['fieldNomeManual', 'fieldTelManual', 'fieldNascManual'].forEach(function(id) {
        const el = document.getElementById(id);
        if (el) el.style.display = temCliente ? 'none' : '';
    });
    const hint = document.getElementById('novoClienteHint');
    if (hint) hint.style.display = temCliente ? 'none' : '';
    if (temCliente) {
        // Limpa para não cadastrar 2x por engano
        const n = document.getElementById('clienteNomeManual'); if (n) n.value = '';
        const t = document.getElementById('clienteTelefoneManual'); if (t) t.value = '';
        const d = document.getElementById('clienteDataNascimento'); if (d) d.value = '';
    }
}
function clienteIdAtual() {
    return document.querySelector('input[name="cliente_id"]')?.value?.trim() || '';
}
document.getElementById('formNovoAgendamento')?.addEventListener('submit', function(e) {
    const clienteId = document.querySelector('input[name="cliente_id"]')?.value?.trim();
    const nomeManual = document.getElementById('clienteNomeManual')?.value?.trim();
    if (!clienteId && !nomeManual) {
        e.preventDefault();
        Swal.fire({title:'Informe o cliente', text:'Selecione um existente ou digite o nome.', icon:'warning'});
        return false;
    }
    if (getServicosSelecionados().length===0) {
        e.preventDefault();
        Swal.fire({title:'Selecione o serviço', text:'Escolha ao menos um serviço.', icon:'warning'});
        return false;
    }
    if (!document.getElementById('horarioSelect')?.value) {
        e.preventDefault();
        Swal.fire({title:'Selecione o horário', text:'Escolha um horário disponível.', icon:'warning'});
        return false;
    }
});
document.addEventListener('DOMContentLoaded', carregarHorarios);
document.addEventListener('DOMContentLoaded', function() { toggleNovoClienteFields(!!clienteIdAtual()); });
// Livewire v3 events
document.addEventListener('livewire:init', function() {
    if (window.Livewire?.on) {
        Livewire.on('cliente-selecionado', () => toggleNovoClienteFields(true));
        Livewire.on('cliente-limpo', () => toggleNovoClienteFields(false));
        Livewire.on('cliente-criado', () => toggleNovoClienteFields(true));
    }
});
// Fallback: observa o hidden cliente_id (Livewire re-render)
(function() {
    const obs = new MutationObserver(() => toggleNovoClienteFields(!!clienteIdAtual()));
    const loop = setInterval(() => {
        const h = document.querySelector('input[name="cliente_id"]');
        if (h) { obs.observe(h.parentElement || document.body, { childList: true, subtree: true, attributes: true }); clearInterval(loop); toggleNovoClienteFields(!!clienteIdAtual()); }
    }, 300);
})();
</script>
@endpush
