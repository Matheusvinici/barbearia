@extends('layouts.app')

@php
if (!function_exists('plHistRoute')) {
    function plHistRoute($clienteId) {
        if (request()->route('barbearia')) {
            return route('tenant.admin.clientes-planos.historico', [request()->route('barbearia')->slug, $clienteId]);
        }
        return route('admin.clientes-planos.historico', $clienteId);
    }
}
@endphp

@section('title', 'Relatório de Planos')
@section('breadcrumb', 'Relatórios / Planos')

@section('content')
@include('admin.relatorios._hub')

@push('styles')
<style>
.rel-stats { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; margin-bottom: 1.5rem; }
@media (max-width: 1100px) { .rel-stats { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 640px) { .rel-stats { grid-template-columns: repeat(2, 1fr); } }
.rel-stat { background: var(--card-solid); border: 1px solid var(--border); border-radius: 16px; padding: 16px 18px; }
.rel-stat.destaque { border: 2px solid var(--warning); background: var(--bg-input); }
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
table.rel-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; min-width: 900px; padding: 0 12px; }
table.rel-table thead th { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--text-muted); padding: 4px 14px; text-align: left; white-space: nowrap; }
table.rel-table thead th.num, table.rel-table td.num { text-align: right; }
table.rel-table tbody td { padding: 10px 14px; font-size: 13.5px; background: var(--bg-input); }
table.rel-table tbody tr td:first-child { border-radius: 12px 0 0 12px; }
table.rel-table tbody tr td:last-child { border-radius: 0 12px 12px 0; }
table.rel-table tfoot td { padding: 12px 14px; font-weight: 800; border-top: 2px solid var(--border-strong); font-size: 14px; font-variant-numeric: tabular-nums; }
.badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 800; }
.b-verde { background: var(--success-bg); color: var(--success); }
.b-vermelho { background: var(--danger-bg); color: var(--danger); }
.b-cinza { background: var(--border); color: var(--text-muted); }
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
        <h4 class="mb-0">Relatório de Planos</h4>
        <small class="text-muted">Pendentes de pagamento · pagos · ativos · previsão a receber</small>
    </div>
</div>

<div class="rel-stats">
    <div class="rel-stat destaque">
        <div class="l">Previsão a receber (ativos)</div>
        <div class="v" style="color:var(--warning, #e0a800);">R$ {{ number_format($previsaoAtivos, 2, ',', '.') }}</div>
        <div class="s">{{ $qtdAtivosPendente }} plano(s) ativo(s) com débito</div>
    </div>
    <div class="rel-stat">
        <div class="l">Total contratado (filtro)</div>
        <div class="v">R$ {{ number_format($totalContratado, 2, ',', '.') }}</div>
        <div class="s">{{ $qtd }} plano(s) · {{ $percQuitado }}% quitados</div>
    </div>
    <div class="rel-stat">
        <div class="l">Já recebido / pago (filtro)</div>
        <div class="v" style="color:var(--success)">R$ {{ number_format($totalRecebido, 2, ',', '.') }}</div>
        <div class="s">{{ $qtdQuitados }} quitado(s)</div>
    </div>
    <div class="rel-stat">
        <div class="l">Ainda não pago (filtro)</div>
        <div class="v" style="color:var(--danger)">R$ {{ number_format($totalAReceber, 2, ',', '.') }}</div>
        <div class="s">falta receber nestes planos</div>
    </div>
    <div class="rel-stat">
        <div class="l">Planos no filtro</div>
        <div class="v">{{ $qtd }}</div>
        <div class="s">{{ $qtdQuitados }} pagos · {{ $qtd - $qtdQuitados }} pendentes</div>
    </div>
</div>

<div class="charts">
    <div class="chart-box">
        <h6>Recebido x a receber (filtro)</h6>
        <canvas id="chPizza"></canvas>
    </div>
    <div class="chart-box">
        <h6>Recebido de planos por mês (caixa)</h6>
        <canvas id="chMeses"></canvas>
    </div>
</div>

<div class="panel">
    <div class="panel-header">Filtros</div>
    <form method="GET" action="" class="filter-bar" style="border:none;border-radius:0;margin:0">
        <div class="fld">
            <label>Situação</label>
            <select name="situacao">
                <option value="pendentes" {{ $situacao=='pendentes'?'selected':'' }}>Pendentes de pagamento</option>
                <option value="pagos" {{ $situacao=='pagos'?'selected':'' }}>Pagos / quitados</option>
                <option value="ativos" {{ $situacao=='ativos'?'selected':'' }}>Ativos</option>
                <option value="vencidos" {{ $situacao=='vencidos'?'selected':'' }}>Vencidos</option>
                <option value="todos" {{ $situacao=='todos'?'selected':'' }}>Todos</option>
            </select>
        </div>
        <div class="fld">
            <label>Cliente</label>
            <input type="text" name="busca" placeholder="Nome, telefone..." value="{{ $busca }}" style="min-width:180px">
        </div>
        <div class="fld">
            <label>Venc. de</label>
            <input type="date" name="venc_de" value="{{ $vencDe }}">
        </div>
        <div class="fld">
            <label>Venc. até</label>
            <input type="date" name="venc_ate" value="{{ $vencAte }}">
        </div>
        <div class="fld">
            <label>&nbsp;</label>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Filtrar</button>
                <a href="{{ url()->current() }}" class="btn btn-outline-secondary">Limpar</a>
            </div>
        </div>
    </form>
</div>

<div class="panel">
    <div class="panel-header">Planos ({{ $planos->total() }})</div>
    <div class="table-wrap">
        <table class="rel-table">
            <thead><tr><th>Cliente</th><th>Plano</th><th>Validade</th><th class="num">Total</th><th class="num">Pago</th><th class="num">Falta (previsão)</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($planos as $p)
                @php
                    $val = $p->vencimento ?? $p->data_fim;
                    $tot = (float) ($p->plano_valor_calc ?? 0);
                    $pg = (float) ($p->valor_pago ?? 0);
                    $fal = max(0, $tot - $pg);
                    $st = $fal <= 0.009 ? '<span class="badge b-verde">Pago</span>' : '<span class="badge b-vermelho">Pendente</span>';
                    if ($p->expirado) $st .= ' <span class="badge b-cinza">Vencido</span>';
                    if (!$p->ativo) $st .= ' <span class="badge b-cinza">Encerrado</span>';
                @endphp
                <tr>
                    <td><strong>{{ $p->cliente->nome ?? '-' }}</strong><br><small class="text-muted">{{ $p->cliente->telefone ?? '' }}</small></td>
                    <td>{{ $p->plano->nome ?? '-' }} <span class="text-muted">#{{ $p->id }}</span></td>
                    <td>{{ $val ? $val->format('d/m/Y') : '-' }}</td>
                    <td class="num">R$ {{ number_format($tot, 2, ',', '.') }}</td>
                    <td class="num" style="color:var(--success)">R$ {{ number_format($pg, 2, ',', '.') }}</td>
                    <td class="num" style="color:var(--danger);font-weight:800">R$ {{ number_format($fal, 2, ',', '.') }}</td>
                    <td>{!! $st !!}</td>
                    <td><a href="{{ plHistRoute($p->cliente_id) }}" class="btn btn-sm btn-outline-primary">abrir</a></td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted py-4">Nenhum plano nesta situação. Ajuste os filtros.</td></tr>
                @endforelse
            </tbody>
            @if($planos->total() > 0)
            <tfoot><tr>
                <td colspan="3" class="text-end">Totais do filtro</td>
                <td class="num">R$ {{ number_format($totalContratado, 2, ',', '.') }}</td>
                <td class="num">R$ {{ number_format($totalRecebido, 2, ',', '.') }}</td>
                <td class="num">R$ {{ number_format($totalAReceber, 2, ',', '.') }}</td>
                <td colspan="2"></td>
            </tr></tfoot>
            @endif
        </table>
    </div>
    @if($planos->hasPages())
    <div class="px-3 py-2">{{ $planos->links() }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function(){
    if (typeof Chart === 'undefined') return;
    const fmt = v => 'R$ ' + Number(v).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const p1 = document.getElementById('chPizza');
    if (p1) new Chart(p1, { type: 'doughnut',
        data: { labels: ['Já recebido', 'Ainda não pago'], datasets: [{ data: [{{ $totalRecebido }}, {{ $totalAReceber }}], backgroundColor: ['#198754', '#dc3545'], borderWidth: 0 }] },
        options: { plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: c => ' ' + fmt(c.parsed) } } } }
    });
    const p2 = document.getElementById('chMeses');
    if (p2) new Chart(p2, { type: 'bar',
        data: { labels: {!! json_encode(array_column($mesesGraf, 'mes')) !!}, datasets: [{ label: 'Recebido', data: {!! json_encode(array_column($mesesGraf, 'total')) !!}, backgroundColor: '#0d6efd', borderRadius: 8 }] },
        options: { plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => ' ' + fmt(c.parsed.y) } } }, scales: { y: { ticks: { callback: v => 'R$ ' + Number(v).toLocaleString('pt-BR') } } } }
    });
})();
</script>
@endpush
