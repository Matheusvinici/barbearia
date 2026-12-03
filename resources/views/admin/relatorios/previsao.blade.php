@extends('layouts.app')

@section('title', 'Previsão do Mês')
@section('breadcrumb', 'Relatórios / Previsão')

@section('content')
@include('admin.relatorios._hub')

@push('styles')
<style>
.rel-stats { display: grid; grid-template-columns: repeat(6, 1fr); gap: 12px; margin-bottom: 1.5rem; }
@media (max-width: 1100px) { .rel-stats { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 640px) { .rel-stats { grid-template-columns: repeat(2, 1fr); } }
.rel-stat { background: var(--card-solid); border: 1px solid var(--border); border-radius: 16px; padding: 16px 18px; }
.rel-stat.destaque { border: 2px solid var(--accent); background: var(--bg-input); }
.rel-stat .l { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); }
.rel-stat .v { font-size: 22px; font-weight: 800; letter-spacing: -.02em; margin-top: 4px; font-variant-numeric: tabular-nums; }
.rel-stat .s { font-size: 11.5px; color: var(--text-muted); margin-top: 2px; }
.filter-bar { background: var(--card-solid); border: 1px solid var(--border); border-radius: 16px; padding: 14px 18px; display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 1.5rem; }
.filter-bar .fld { display: flex; flex-direction: column; gap: 4px; }
.filter-bar label { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: var(--text-muted); }
.filter-bar select, .filter-bar input { height: 38px; padding: 0 12px; border-radius: 10px; border: 1.5px solid var(--border-strong); background: var(--bg-input); color: var(--text); font-family: inherit; font-size: 13.5px; }
.filter-bar .btn { height: 38px; padding: 0 18px; border-radius: 10px; font-weight: 700; font-size: 13.5px; }
.panel { background: var(--card-solid); border: 1px solid var(--border); border-radius: 18px; overflow: hidden; margin-bottom: 1.5rem; }
.panel-header { padding: 16px 20px; border-bottom: 1px solid var(--border); font-weight: 800; font-size: 15px; }
.table-wrap { overflow-x: auto; }
table.rel-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; min-width: 760px; padding: 0 12px; }
table.rel-table thead th { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); padding: 4px 14px; text-align: left; white-space: nowrap; }
table.rel-table thead th.num, table.rel-table td.num { text-align: right; }
table.rel-table tbody td { padding: 10px 14px; font-size: 13.5px; background: var(--bg-input); }
table.rel-table tbody tr td:first-child { border-radius: 12px 0 0 12px; }
table.rel-table tbody tr td:last-child { border-radius: 0 12px 12px 0; }
.charts { display: grid; grid-template-columns: 1fr 2fr; gap: 12px; margin-bottom: 1.5rem; }
@media (max-width: 900px) { .charts { grid-template-columns: 1fr; } }
.chart-box { background: var(--card-solid); border: 1px solid var(--border); border-radius: 16px; padding: 16px 18px; }
.chart-box h6 { margin: 0 0 10px; font-size: 13px; font-weight: 800; }
.chart-box canvas { max-height: 260px; }
.num { font-variant-numeric: tabular-nums; white-space: nowrap; }
</style>
@endpush

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Previsão do Mês</h4>
        <small class="text-muted">Orçamento se todos os agendados forem realizados · taxas de realização e cancelamento</small>
    </div>
</div>

<div class="panel">
    <form method="GET" action="" class="filter-bar" style="border:none;border-radius:0;margin:0">
        <div class="fld">
            <label>Mês</label>
            <select name="mes">
                @foreach($mesesList as $m)
                <option value="{{ $m }}" {{ (int)$mes === (int)$m ? 'selected' : '' }}>{{ \Carbon\Carbon::create(null, $m, 1)->translatedFormat('F') }}</option>
                @endforeach
            </select>
        </div>
        <div class="fld">
            <label>Ano</label>
            <select name="ano">
                @foreach($anosList as $a)
                <option value="{{ $a }}" {{ (int)$ano === (int)$a ? 'selected' : '' }}>{{ $a }}</option>
                @endforeach
            </select>
        </div>
        <div class="fld">
            <label>Profissional</label>
            <select name="barbeiro_id" style="min-width:180px">
                <option value="">Todos</option>
                @foreach($barbeiros as $b)
                <option value="{{ $b->id }}" {{ (string)$barbeiroId === (string)$b->id ? 'selected' : '' }}>{{ $b->nome }}</option>
                @endforeach
            </select>
        </div>
        @if(!request()->route('barbearia'))
        <div class="fld">
            <label>Unidade</label>
            <select name="barbearia_id">
                <option value="">Todas</option>
                @foreach($barbearias as $b)
                <option value="{{ $b->id }}" {{ (string)$barbeariaId === (string)$b->id ? 'selected' : '' }}>{{ $b->nome }}</option>
                @endforeach
            </select>
        </div>
        @endif
        <div class="fld">
            <label>&nbsp;</label>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="{{ url()->current() }}" class="btn btn-outline-secondary">Limpar</a>
            </div>
        </div>
    </form>
</div>

<div class="rel-stats">
    <div class="rel-stat destaque">
        <div class="l">Previsão do mês (se todos realizarem)</div>
        <div class="v">R$ {{ number_format($previsaoTotal, 2, ',', '.') }}</div>
        <div class="s">realizado + agendado</div>
    </div>
    <div class="rel-stat">
        <div class="l">Já realizado</div>
        <div class="v" style="color:var(--success)">R$ {{ number_format($valRealizado, 2, ',', '.') }}</div>
        <div class="s">{{ $nReal }} atendimento(s)</div>
    </div>
    <div class="rel-stat">
        <div class="l">A realizar (agendado)</div>
        <div class="v" style="color:var(--accent-soft)">R$ {{ number_format($valPrevisto, 2, ',', '.') }}</div>
        <div class="s">{{ $nAg }} agendamento(s)</div>
    </div>
    <div class="rel-stat">
        <div class="l">Perdido (cancel./ausente)</div>
        <div class="v" style="color:var(--danger)">R$ {{ number_format($valPerdido, 2, ',', '.') }}</div>
        <div class="s">{{ $nCanc }} ocorrência(s)</div>
    </div>
    <div class="rel-stat">
        <div class="l">Taxa de realização</div>
        <div class="v">{{ $taxaRealizacao === null ? '—' : number_format($taxaRealizacao, 1, ',', '.') . '%' }}</div>
        <div class="s">realizados ÷ concluídos</div>
    </div>
    <div class="rel-stat">
        <div class="l">Taxa de cancelamento</div>
        <div class="v">{{ $taxaCancelamento === null ? '—' : number_format($taxaCancelamento, 1, ',', '.') . '%' }}</div>
        <div class="s">cancel. + ausentes ÷ concluídos</div>
    </div>
</div>

<div class="charts">
    <div class="chart-box">
        <h6>Valores por situação</h6>
        <canvas id="chStatus"></canvas>
    </div>
    <div class="chart-box">
        <h6>Por dia: realizado x a realizar (R$)</h6>
        <canvas id="chDias"></canvas>
    </div>
</div>

<div class="panel">
    <div class="panel-header">Dia a dia do mês</div>
    <div class="table-wrap">
        <table class="rel-table">
            <thead><tr><th>Dia</th><th class="num">Agendados</th><th class="num">Realizados</th><th class="num">Canc./Aus.</th><th class="num">A realizar (R$)</th><th class="num">Realizado (R$)</th></tr></thead>
            <tbody>
                @foreach($porDia as $d)
                <tr>
                    <td><strong>{{ $d['data_br'] }}</strong></td>
                    <td class="num">{{ $d['qtd_ag'] }}</td>
                    <td class="num">{{ $d['qtd_real'] }}</td>
                    <td class="num">{{ $d['qtd_canc'] }}</td>
                    <td class="num" style="color:var(--accent-soft)">R$ {{ number_format($d['val_prev'], 2, ',', '.') }}</td>
                    <td class="num" style="color:var(--success)">R$ {{ number_format($d['val_real'], 2, ',', '.') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function(){
    if (typeof Chart === 'undefined') return;
    const fmt = v => 'R$ ' + Number(v).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const s = document.getElementById('chStatus');
    if (s) new Chart(s, { type: 'doughnut',
        data: { labels: ['Realizado', 'A realizar', 'Perdido'], datasets: [{ data: [{{ $valRealizado }}, {{ $valPrevisto }}, {{ $valPerdido }}], backgroundColor: ['#198754', '#0d6efd', '#dc3545'], borderWidth: 0 }] },
        options: { plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: c => ' ' + fmt(c.parsed) } } } }
    });
    const dd = document.getElementById('chDias');
    if (dd) new Chart(dd, { type: 'bar',
        data: { labels: {!! json_encode(array_column($porDia, 'data_br')) !!},
            datasets: [
                { label: 'Realizado', data: {!! json_encode(array_column($porDia, 'val_real')) !!}, backgroundColor: '#198754', borderRadius: 4 },
                { label: 'A realizar', data: {!! json_encode(array_column($porDia, 'val_prev')) !!}, backgroundColor: '#0d6efd', borderRadius: 4 }
            ] },
        options: { plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': ' + fmt(c.parsed.y) } } }, scales: { x: { stacked: false }, y: { ticks: { callback: v => 'R$ ' + Number(v).toLocaleString('pt-BR') } } } }
    });
})();
</script>
@endpush
