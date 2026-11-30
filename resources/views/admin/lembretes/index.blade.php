@extends('layouts.app')

@section('title', 'Lembretes')

@php
    $slug = request()->route('barbearia')?->slug;
    $avatarClasses = ['av-amber', 'av-blue', 'av-green', 'av-purple', 'av-pink', 'av-red'];
    if (!function_exists('getInitials')) {
        function getInitials($name) {
            $parts = explode(' ', trim($name));
            $i = mb_substr($parts[0] ?? '', 0, 1);
            if (isset($parts[1])) $i .= mb_substr($parts[1], 0, 1);
            return strtoupper($i);
        }
    }
    $mesUrl = function($m, $a) use ($slug) {
        $base = $slug ? route('tenant.admin.lembretes.index', $slug) : route('admin.lembretes.index');
        return $base . '?mes=' . $m . '&ano=' . $a;
    };
@endphp

@section('breadcrumb')
<svg class="icon icon-sm"><use href="#i-home"/></svg>
<span class="sep">/</span>
<span class="current">Lembretes</span>
@endsection

@section('subtitle')
<span class="live-dot"></span>
<span>Ao vivo</span>
<span class="pipe">·</span>
<span>{{ $totalComData }} clientes com aniversário cadastrado</span>
@endsection

@section('topbar-actions')
<div class="search-box">
    <svg class="icon icon-sm"><use href="#i-search"/></svg>
    <input type="text" placeholder="Buscar aniversariante…" id="searchInput">
    <span class="kbd">⌘K</span>
</div>
@endsection

@push('styles')
<style>
.icon { width: 22px; height: 22px; display: inline-flex; flex-shrink: 0; }
.icon-sm { width: 18px; height: 18px; }
.search-box { position: relative; width: 280px; }
.search-box .icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-faint); pointer-events: none; }
.search-box input { width: 100%; height: 44px; padding: 0 14px 0 42px; border-radius: 12px; border: 1px solid var(--border-strong); background: var(--card-solid); color: var(--text); font-family: inherit; font-size: 14px; }
.search-box input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 4px var(--accent-glow); }
.search-box .kbd { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); font-size: 10.5px; font-weight: 700; color: var(--text-faint); border: 1px solid var(--border-strong); background: var(--bg); padding: 2px 6px; border-radius: 5px; }
.stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5rem; margin-bottom: 2rem; }
.stat-card { background: var(--card-solid); border: 1px solid var(--border); border-radius: 20px; padding: 1.75rem; position: relative; overflow: hidden; }
.stat-top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.4rem; }
.stat-icon { width: 52px; height: 52px; border-radius: 14px; display: grid; place-items: center; }
.stat-icon.amber { background: var(--accent-glow); color: var(--accent); }
.stat-icon.green { background: var(--success-bg); color: var(--success); }
.stat-icon.blue { background: var(--info-bg); color: var(--info); }
.stat-icon.purple { background: var(--purple-bg); color: var(--purple); }
.stat-label { font-size: 0.875rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px; }
.stat-value { font-size: 2.4rem; font-weight: 800; letter-spacing: -1.5px; line-height: 1; }
.stat-sub { font-size: 0.78rem; color: var(--text-faint); margin-top: 10px; font-weight: 500; }
.panel { background: var(--card-solid); border: 1px solid var(--border); border-radius: 24px; overflow: hidden; margin-bottom: 1.5rem; }
.panel-header { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.panel-title-wrap { display: flex; align-items: center; gap: 14px; }
.panel-title-icon { width: 40px; height: 40px; border-radius: 11px; background: var(--accent-glow); color: var(--accent); display: grid; place-items: center; }
.panel-title { font-size: 1.1rem; font-weight: 700; margin: 0; }
.panel-subtitle { font-size: 0.8rem; color: var(--text-muted); margin-top: 2px; }
.toolbar { padding: 1rem 1.5rem; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; border-bottom: 1px solid var(--border); }
.toolbar-spacer { flex: 1; }
.result-count { font-size: 13px; color: var(--text-muted); }
.result-count strong { color: var(--text); }
.table-wrap { overflow-x: auto; padding: 0 1.5rem; -webkit-overflow-scrolling: touch; }
.appointments-table { width: 100%; border-collapse: separate; border-spacing: 0 10px; min-width: 920px; }
.appointments-table thead th { text-align: center; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-muted); padding: 0 22px 8px; white-space: nowrap; }
.appointments-table tbody td { padding: 1rem 22px; font-size: 14px; vertical-align: middle; }
.appointments-table tbody tr { background: var(--bg-input); transition: all 0.2s ease; }
.appointments-table tbody tr:hover { background: var(--card-hover); }
.appointments-table tbody td:first-child { border-radius: 14px 0 0 14px; }
.appointments-table tbody td:last-child { border-radius: 0 14px 14px 0; }
.client-cell { display: flex; align-items: center; gap: 12px; min-width: 0; }
.client-avatar { width: 38px; height: 38px; border-radius: 50%; display: grid; place-items: center; font-weight: 700; color: white; font-size: 12.5px; flex-shrink: 0; }
.av-amber { background: linear-gradient(135deg, #f5b544, #e89538); }
.av-blue { background: linear-gradient(135deg, #60a5fa, #3b82f6); }
.av-green { background: linear-gradient(135deg, #4ade80, #22c55e); }
.av-red { background: linear-gradient(135deg, #f87171, #ef4444); }
.av-purple { background: linear-gradient(135deg, #c084fc, #a855f7); }
.av-pink { background: linear-gradient(135deg, #f472b6, #ec4899); }
.client-name { font-weight: 600; font-size: 14px; }
.client-meta { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
.status-badge { display: inline-flex; align-items: center; gap: 7px; padding: 5px 11px 5px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.status-badge::before { content: ''; width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
.status-completed { background: var(--success-bg); color: var(--success); }
.status-completed::before { background: var(--success); }
.status-confirmed { background: var(--info-bg); color: var(--info); }
.status-confirmed::before { background: var(--info); }
.status-pending { background: var(--warning-bg); color: var(--warning); }
.status-pending::before { background: var(--warning); animation: pulse-dot 2s infinite; }
.value-cell { font-weight: 700; font-size: 14.5px; white-space: nowrap; }
.actions-cell { display: flex; gap: 6px; justify-content: flex-start; flex-wrap: wrap; }
.action-btn { height: 34px; min-width: 90px; padding: 0 12px; border-radius: 9px; border: none; background: var(--success); color: #fff; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-size: 12px; font-weight: 700; font-family: inherit; white-space: nowrap; text-decoration: none; }
.action-btn:hover { color: #fff; opacity: 0.88; }
.btn-ghost-c { height: 34px; padding: 0 12px; border-radius: 10px; background: transparent; color: var(--text-muted); border: 1px solid var(--border-strong); font-weight: 700; font-size: 12.5px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; white-space: nowrap; }
.btn-ghost-c:hover { color: var(--text); border-color: var(--accent); }
/* calendário igual modelo da agenda */
.mes-wrap { padding: 1.25rem 1.5rem; overflow-x: auto; }
.mes-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 8px; min-width: 760px; }
.mes-dow { text-align: center; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; color: var(--text-muted); padding: 4px 0; }
.mes-cell { background: var(--bg-input); border: 1px solid var(--border); border-radius: 12px; min-height: 128px; padding: 8px; display: flex; flex-direction: column; gap: 5px; }
.mes-cell.out { opacity: 0.45; }
.mes-cell.today { border: 1.5px solid var(--accent); box-shadow: 0 0 0 3px var(--accent-glow); }
.mes-top { display: flex; align-items: center; justify-content: space-between; }
.mes-num { font-weight: 800; font-size: 14px; width: 26px; height: 26px; border-radius: 8px; display: grid; place-items: center; }
.mes-cell.today .mes-num { background: var(--accent); color: #0d0d12; }
.mes-total { font-size: 11px; font-weight: 700; color: var(--accent); }
.mes-chip { font-size: 11px; font-weight: 600; background: var(--card-solid); border: 1px solid var(--border); border-radius: 8px; padding: 4px 7px; color: var(--text); line-height: 1.3; display: flex; align-items: center; justify-content: space-between; gap: 6px; text-decoration: none; }
.mes-chip:hover { border-color: var(--accent); }
.mes-chip b { color: var(--accent); }
.mes-empty { font-size: 11px; color: var(--text-faint); text-align: center; }
.panel-footer { padding: 0.5rem 1.5rem 1.25rem; display: flex; align-items: center; justify-content: space-between; }
.result-info { font-size: 13px; color: var(--text-muted); }
.live-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--success); box-shadow: 0 0 0 4px var(--success-bg); animation: pulse-dot 2s infinite; display: inline-block; }
.pipe { color: var(--text-faint); }
@keyframes pulse-dot { 0%,100% { opacity: 1; } 50% { opacity: 0.4; } }
.fade-in { animation: fadeInUp 400ms ease both; }
@keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
.nav-btns { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
@media (max-width: 1200px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } .search-box { width: 220px; } }
@media (max-width: 768px) {
  .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; }
  .stat-card { padding: 1.1rem; } .stat-value { font-size: 1.6rem; }
  .table-wrap { padding: 0 1rem; overflow-x: visible; }
  .appointments-table { min-width: 0; border-spacing: 0; }
  .appointments-table thead { display: none; }
  .appointments-table, .appointments-table tbody, .appointments-table tr, .appointments-table td { display: block; width: 100%; }
  .appointments-table tbody tr { padding: 14px 16px; border: 1px solid var(--border); border-radius: 16px; margin-bottom: 12px; background: var(--bg-input); }
  .appointments-table tbody td { padding: 7px 0; display: flex; justify-content: space-between; align-items: center; gap: 12px; text-align: right; }
  .appointments-table tbody td::before { content: attr(data-label); font-size: 11px; font-weight: 700; color: var(--text-faint); text-transform: uppercase; letter-spacing: 0.1em; text-align: left; }
  .appointments-table tbody td.actions-cell { justify-content: stretch; }
  .appointments-table tbody td.actions-cell::before { display: none; }
  .actions-cell .action-btn { flex: 1; height: 42px; }
  .search-box { width: 100%; }
}
</style>
@endpush

@section('content')
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <defs>
        <symbol id="i-home" viewBox="0 0 24 24" fill="none"><path d="M9.02 2.84L4.04 6.74c-.68.54-1.17 1.71-1.17 2.58v7.04c0 1.83 1.49 3.34 3.32 3.34h11.62c1.83 0 3.32-1.49 3.32-3.33V9.4c0-.93-.53-2.07-1.23-2.6l-5.71-4.04c-1.01-.72-2.55-.69-3.54.06z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 17.5v-3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></symbol>
        <symbol id="i-search" viewBox="0 0 24 24" fill="none"><circle cx="11.5" cy="11.5" r="8.5" stroke="currentColor" stroke-width="1.6"/><path d="M21 21l-4.35-4.35" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></symbol>
        <symbol id="i-cake" viewBox="0 0 24 24" fill="none"><path d="M3 18.5c0-1.5 1-2.5 2.5-2.5H18c1.5 0 3 1 3 2.5V21H3v-2.5z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M12 8V4M12 4L10.5 2.5M12 4l1.5-1.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-check" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-clock" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.6"/><path d="M12 7.5V12l3 1.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-people" viewBox="0 0 24 24" fill="none"><path d="M16.67 20.17v-1.5c0-2.07-1.68-3.75-3.75-3.75H5.42c-2.07 0-3.75 1.68-3.75 3.75v1.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9.17" cy="7.42" r="3.75" stroke="currentColor" stroke-width="1.6"/></symbol>
    </defs>
</svg>

<section class="stats-grid">
    <div class="stat-card fade-in">
        <div class="stat-top"><div class="stat-icon amber"><svg class="icon"><use href="#i-cake"/></svg></div></div>
        <div class="stat-label">Com aniversário cadastrado</div>
        <div class="stat-value">{{ $totalComData }}</div>
        <div class="stat-sub">clientes</div>
    </div>
    <div class="stat-card fade-in">
        <div class="stat-top"><div class="stat-icon green"><svg class="icon"><use href="#i-check"/></svg></div></div>
        <div class="stat-label">Aniversário hoje</div>
        <div class="stat-value">{{ $hojeCount }}</div>
        <div class="stat-sub">parabéns! 🎉</div>
    </div>
    <div class="stat-card fade-in">
        <div class="stat-top"><div class="stat-icon blue"><svg class="icon"><use href="#i-clock"/></svg></div></div>
        <div class="stat-label">Próximos 7 dias</div>
        <div class="stat-value">{{ $prox7 }}</div>
        <div class="stat-sub">prepare o zap</div>
    </div>
    <div class="stat-card fade-in">
        <div class="stat-top"><div class="stat-icon purple"><svg class="icon"><use href="#i-people"/></svg></div></div>
        <div class="stat-label">Neste mês</div>
        <div class="stat-value">{{ $noMes }}</div>
        <div class="stat-sub">{{ $mesLabel }}</div>
    </div>
</section>

<section class="panel fade-in">
    <div class="panel-header">
        <div class="panel-title-wrap">
            <div class="panel-title-icon"><svg class="icon"><use href="#i-cake"/></svg></div>
            <div>
                <h2 class="panel-title">Aniversários mais próximos</h2>
                <div class="panel-subtitle">Clique no Zap para enviar parabéns direto</div>
            </div>
        </div>
    </div>
    <div class="toolbar">
        <div class="toolbar-spacer"></div>
        <div class="result-count"><strong id="resultCount">{{ count($lista) }}</strong> aniversariantes</div>
    </div>
    <div class="table-wrap">
        <table class="appointments-table">
            <thead>
                <tr>
                    <th style="text-align:left;">Ações</th>
                    <th>Cliente</th>
                    <th>Nascimento</th>
                    <th>Próximo</th>
                    <th>Telefone</th>
                </tr>
            </thead>
            <tbody id="anivBody">
                @forelse($lista as $i => $a)
                @php
                    $avClass = $avatarClasses[($a['id'] ?? 0) % 6];
                    $badge = $a['dias'] === 0 ? 'status-completed' : ($a['dias'] <= 7 ? 'status-pending' : 'status-confirmed');
                    $quando = $a['dias'] === 0 ? 'Hoje 🎉' : ($a['dias'] === 1 ? 'Amanhã' : "Em {$a['dias']} dias");
                @endphp
                <tr data-search="{{ e($a['search']) }}">
                    <td data-label="Ações">
                        <div class="actions-cell">
                            @if($a['wa'])
                            <a href="{{ $a['wa'] }}" target="_blank" class="action-btn"><span>💬 Zap Parabéns</span></a>
                            @else
                            <span style="color:var(--text-muted);font-size:12px;">Sem zap</span>
                            @endif
                        </div>
                    </td>
                    <td data-label="Cliente">
                        <div class="client-cell">
                            <div class="client-avatar {{ $avClass }}">{{ getInitials($a['nome']) }}</div>
                            <div style="min-width:0;"><div class="client-name">{{ $a['nome'] }}</div><div class="client-meta">faz {{ $a['idade'] }} anos</div></div>
                        </div>
                    </td>
                    <td data-label="Nascimento"><div class="value-cell">{{ $a['nascimento_br'] }}</div></td>
                    <td data-label="Próximo">
                        <div><div class="value-cell">{{ $a['prox_br'] }}</div><div style="margin-top:4px;"><span class="status-badge {{ $badge }}">{{ $quando }}</span></div></div>
                    </td>
                    <td data-label="Telefone"><div class="value-cell" style="font-weight:500;">{{ $a['telefone'] }}</div></td>
                </tr>
                @empty
                <tr><td colspan="5" style="text-align:center;padding:40px;color:var(--text-muted);">Nenhum cliente com data de nascimento. Cadastre no perfil do cliente.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="panel-footer"><div class="result-info">Mostrando <strong id="showingCount">{{ count($lista) }}</strong> aniversariantes</div></div>
</section>

<section class="panel fade-in">
    <div class="panel-header">
        <div class="panel-title-wrap">
            <div class="panel-title-icon"><svg class="icon"><use href="#i-cake"/></svg></div>
            <div><h2 class="panel-title">Calendário — {{ $mesLabel }}</h2></div>
        </div>
        <div class="nav-btns">
            <a class="btn-ghost-c" href="{{ $mesUrl($prevMes->month, $prevMes->year) }}">← Mês anterior</a>
            <a class="btn-ghost-c" href="{{ $mesUrl(\Carbon\Carbon::today()->month, \Carbon\Carbon::today()->year) }}">Hoje</a>
            <a class="btn-ghost-c" href="{{ $mesUrl($nextMes->month, $nextMes->year) }}">Próximo mês →</a>
        </div>
    </div>
    <div class="mes-wrap">
        <div class="mes-grid">
            @foreach(['seg','ter','qua','qui','sex','sáb','dom'] as $dow)
            <div class="mes-dow">{{ $dow }}</div>
            @endforeach
            @foreach($mesGrade as $semana)
                @foreach($semana as $dia)
                @php
                    $key = $dia->format('Y-m-d');
                    $itens = $porDia[$key] ?? [];
                    $isToday = $key === \Carbon\Carbon::today()->format('Y-m-d');
                    $isOut = (int)$dia->month !== (int)$mes;
                @endphp
                <div class="mes-cell {{ $isToday ? 'today' : '' }} {{ $isOut ? 'out' : '' }}">
                    <div class="mes-top"><span class="mes-num">{{ $dia->day }}</span><span class="mes-total">{{ count($itens) ? count($itens) . ' 🎂' : '' }}</span></div>
                    @forelse($itens as $it)
                    <a class="mes-chip" href="{{ $it['wa'] ?? '#' }}" @if($it['wa']) target="_blank" @endif title="{{ $it['nome'] }} — {{ $it['idade'] }} anos"><b>{{ $it['nome'] ? mb_substr($it['nome'], 0, 12) : '' }}</b><span>🎂 {{ $it['idade'] }}a 💬</span></a>
                    @empty
                    <div class="mes-empty">—</div>
                    @endforelse
                </div>
                @endforeach
            @endforeach
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
(function() {
    const input = document.getElementById('searchInput');
    function filtra() {
        const q = (input?.value || '').toLowerCase().trim();
        const rows = [...document.querySelectorAll('#anivBody tr[data-search]')];
        let shown = 0;
        rows.forEach(r => {
            const ok = !q || (r.dataset.search || '').includes(q);
            r.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        document.getElementById('showingCount').textContent = shown;
        document.getElementById('resultCount').innerHTML = '<strong>' + shown + '</strong> aniversariantes';
    }
    input?.addEventListener('input', filtra);
})();
</script>
@endpush
