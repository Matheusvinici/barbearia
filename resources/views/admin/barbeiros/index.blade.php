@extends('layouts.app')

@section('title', 'Profissionais')

@php
    $__tenantSlug = request()->route('barbearia')?->slug;
    function barbeiroRoute($name, $params = []) {
        $slug = request()->route('barbearia')?->slug;
        if (!$slug) return route('admin.' . $name, $params);
        $params = is_array($params) ? $params : [$params];
        return route('tenant.admin.' . $name, array_merge([$slug], $params));
    }
    $avatarClasses = ['av-amber', 'av-blue', 'av-green', 'av-purple', 'av-pink', 'av-red'];
    if (!function_exists('getInitials')) {
        function getInitials($name) {
            $parts = explode(' ', trim($name));
            $i = mb_substr($parts[0] ?? '', 0, 1);
            if (isset($parts[1])) $i .= mb_substr($parts[1], 0, 1);
            return strtoupper($i);
        }
    }
@endphp

@section('breadcrumb')
<svg class="icon icon-sm"><use href="#i-home"/></svg>
<span class="sep">/</span>
<span class="current">Profissionais</span>
@endsection

@section('subtitle')
<span class="live-dot"></span>
<span>Ao vivo</span>
<span class="pipe">·</span>
<span>Total de {{ $barbeiros->total() }} profissionais</span>
@endsection

@section('topbar-actions')
<div class="search-box">
    <svg class="icon icon-sm"><use href="#i-search"/></svg>
    <input type="text" placeholder="Buscar profissional…" id="searchInput">
    <span class="kbd">⌘K</span>
</div>
<a href="{{ barbeiroRoute('barbeiros.create') }}" class="btn-primary-c">
    <svg class="icon icon-sm"><use href="#i-plus"/></svg>
    Novo Profissional
</a>
@endsection

@push('styles')
<style>
.icon { width: 22px; height: 22px; display: inline-flex; flex-shrink: 0; }
.icon-sm { width: 18px; height: 18px; }
.icon-xs { width: 15px; height: 15px; }
.search-box { position: relative; width: 280px; }
.search-box .icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-faint); pointer-events: none; }
.search-box input { width: 100%; height: 44px; padding: 0 14px 0 42px; border-radius: 12px; border: 1px solid var(--border-strong); background: var(--card-solid); color: var(--text); font-family: inherit; font-size: 14px; transition: all 180ms; }
.search-box input::placeholder { color: var(--text-faint); }
.search-box input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 4px var(--accent-glow); }
.search-box .kbd { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); font-size: 10.5px; font-weight: 700; color: var(--text-faint); border: 1px solid var(--border-strong); background: var(--bg); padding: 2px 6px; border-radius: 5px; }
.btn-primary-c { height: 44px; padding: 0 18px; border-radius: 12px; background: var(--accent); color: #0d0d12; border: none; font-weight: 700; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; transition: all 180ms; box-shadow: 0 8px 22px -8px var(--accent-glow); font-family: inherit; text-decoration: none; white-space: nowrap; }
.btn-primary-c:hover { background: var(--accent-hover); transform: translateY(-1px); box-shadow: 0 12px 28px -8px var(--accent-glow); color: #0d0d12; }
.stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5rem; margin-bottom: 2rem; }
.stat-card { background: var(--card-solid); border: 1px solid var(--border); border-radius: 20px; padding: 1.75rem; position: relative; overflow: hidden; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
.stat-card:hover { border-color: var(--border-strong); transform: translateY(-4px); }
.stat-card::after { content: ''; position: absolute; top: -40px; right: -40px; width: 120px; height: 120px; border-radius: 50%; background: radial-gradient(circle, var(--accent-glow), transparent 70%); opacity: 0; transition: opacity 220ms; }
.stat-card:hover::after { opacity: 1; }
.stat-top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.4rem; }
.stat-icon { width: 52px; height: 52px; border-radius: 14px; display: grid; place-items: center; transition: transform 0.3s ease; }
.stat-card:hover .stat-icon { transform: scale(1.08) rotate(-5deg); }
.stat-icon.amber { background: var(--accent-glow); color: var(--accent); }
.stat-icon.green { background: var(--success-bg); color: var(--success); }
.stat-icon.blue { background: var(--info-bg); color: var(--info); }
.stat-icon.purple { background: var(--purple-bg); color: var(--purple); }
.stat-label { font-size: 0.875rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px; }
.stat-value { font-size: 2.4rem; font-weight: 800; letter-spacing: -1.5px; line-height: 1; }
.stat-sub { font-size: 0.78rem; color: var(--text-faint); margin-top: 10px; font-weight: 500; }
.panel { background: var(--card-solid); border: 1px solid var(--border); border-radius: 24px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); overflow: hidden; }
.panel-header { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.panel-title-wrap { display: flex; align-items: center; gap: 14px; }
.panel-title-icon { width: 40px; height: 40px; border-radius: 11px; background: var(--accent-glow); color: var(--accent); display: grid; place-items: center; }
.panel-title { font-size: 1.1rem; font-weight: 700; margin: 0; letter-spacing: -0.02em; }
.panel-subtitle { font-size: 0.8rem; color: var(--text-muted); margin-top: 2px; }
.toolbar { padding: 1rem 1.5rem; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; border-bottom: 1px solid var(--border); }
.toolbar-spacer { flex: 1; }
.result-count { font-size: 13px; color: var(--text-muted); }
.result-count strong { color: var(--text); font-weight: 700; }
.table-wrap { overflow-x: auto; padding: 0 1.5rem; -webkit-overflow-scrolling: touch; }
.appointments-table { width: 100%; border-collapse: separate; border-spacing: 0 10px; min-width: 920px; }
.appointments-table thead th { text-align: center; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: var(--text-muted); padding: 0 22px 8px; border-bottom: none; background: transparent; white-space: nowrap; }
.appointments-table tbody td { padding: 1rem 22px; border-bottom: none; font-size: 14px; vertical-align: middle; }
.appointments-table tbody tr { background: var(--bg-input); transition: all 0.2s ease; }
.appointments-table tbody tr:hover { background: var(--card-hover); transform: translateX(4px); }
.appointments-table tbody td:first-child { border-radius: 14px 0 0 14px; }
.appointments-table tbody td:last-child { border-radius: 0 14px 14px 0; }
.client-cell { display: flex; align-items: center; gap: 12px; min-width: 0; }
.client-avatar { width: 38px; height: 38px; border-radius: 50%; display: grid; place-items: center; font-weight: 700; color: white; font-size: 12.5px; flex-shrink: 0; letter-spacing: -0.02em; }
.av-amber { background: linear-gradient(135deg, #f5b544, #e89538); }
.av-blue { background: linear-gradient(135deg, #60a5fa, #3b82f6); }
.av-green { background: linear-gradient(135deg, #4ade80, #22c55e); }
.av-red { background: linear-gradient(135deg, #f87171, #ef4444); }
.av-purple { background: linear-gradient(135deg, #c084fc, #a855f7); }
.av-pink { background: linear-gradient(135deg, #f472b6, #ec4899); }
.client-name { font-weight: 600; font-size: 14px; line-height: 1.2; }
.client-meta { font-size: 12px; color: var(--text-muted); margin-top: 3px; display: flex; align-items: center; gap: 5px; }
.service-cell .svc-name { font-weight: 600; font-size: 14px; }
.service-cell .svc-meta { font-size: 12px; color: var(--text-muted); margin-top: 3px; }
.status-badge { display: inline-flex; align-items: center; gap: 7px; padding: 5px 11px 5px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; letter-spacing: 0.01em; white-space: nowrap; }
.status-badge::before { content: ''; width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
.status-pending { background: var(--warning-bg); color: var(--warning); }
.status-pending::before { background: var(--warning); animation: pulse-dot 2s infinite; }
.status-confirmed { background: var(--info-bg); color: var(--info); }
.status-confirmed::before { background: var(--info); }
.status-completed { background: var(--success-bg); color: var(--success); }
.status-completed::before { background: var(--success); }
.status-canceled { background: var(--danger-bg); color: var(--danger); }
.status-canceled::before { background: var(--danger); }
.value-cell { font-weight: 700; font-size: 14.5px; font-variant-numeric: tabular-nums; letter-spacing: -0.01em; }
.actions-cell { display: flex; gap: 6px; justify-content: flex-start; flex-wrap: wrap; }
.action-btn { height: 34px; min-width: 90px; padding: 0 12px; border-radius: 9px; border: none; background: var(--info); color: #fff; display: inline-flex; align-items: center; justify-content: center; gap: 6px; cursor: pointer; transition: all 150ms; font-size: 12px; font-weight: 700; font-family: inherit; white-space: nowrap; text-decoration: none; }
.action-btn:hover { color: #fff; opacity: 0.88; transform: translateY(-1px); box-shadow: 0 6px 16px -6px currentColor; }
.action-btn.warning { background: var(--warning); color: #0d0d12; }
.action-btn.success { background: var(--success); }
.action-btn.danger { background: var(--danger); }
.action-btn.info { background: var(--info); }
.action-btn.neutral { background: var(--border-strong); color: var(--text); }
.action-label { font-size: 12px; }
.badge-c { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; white-space: nowrap; }
.badge-c.gold { background: var(--accent-glow); color: var(--accent); }
.panel-footer { padding: 0.5rem 1.5rem 1.25rem; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.result-info { font-size: 13px; color: var(--text-muted); }
.result-info strong { color: var(--text); font-weight: 700; }
.live-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--success); box-shadow: 0 0 0 4px var(--success-bg); animation: pulse-dot 2s infinite; display: inline-block; }
.pipe { color: var(--text-faint); }
@keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
@keyframes pulse-dot { 0%,100% { opacity: 1; } 50% { opacity: 0.4; } }
.fade-in { animation: fadeInUp 400ms ease both; }
.d1 { animation-delay: 50ms; } .d2 { animation-delay: 100ms; } .d3 { animation-delay: 150ms; } .d4 { animation-delay: 200ms; } .d5 { animation-delay: 250ms; }
@media (max-width: 1200px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } .search-box { width: 220px; } }
@media (max-width: 768px) {
  .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; }
  .stat-card { padding: 1.1rem; }
  .stat-value { font-size: 1.6rem; }
  .table-wrap { padding: 0 1rem; overflow-x: visible; }
  .appointments-table { min-width: 0; border-spacing: 0; }
  .appointments-table thead { display: none; }
  .appointments-table, .appointments-table tbody, .appointments-table tr, .appointments-table td { display: block; width: 100%; }
  .appointments-table tbody tr { padding: 14px 16px; border: 1px solid var(--border); border-radius: 16px; margin-bottom: 12px; background: var(--bg-input); }
  .appointments-table tbody tr:hover { transform: none; }
  .appointments-table tbody td { padding: 7px 0; border: none; display: flex; justify-content: space-between; align-items: center; gap: 12px; text-align: right; }
  .appointments-table tbody td::before { content: attr(data-label); font-size: 11px; font-weight: 700; color: var(--text-faint); text-transform: uppercase; letter-spacing: 0.1em; margin-right: 12px; flex-shrink: 0; text-align: left; }
  .appointments-table tbody td.actions-cell { justify-content: stretch; }
  .appointments-table tbody td.actions-cell::before { display: none; }
  .actions-cell { width: 100%; }
  .actions-cell .action-btn { flex: 1; min-width: 0; height: 42px; }
  .client-cell { flex: 1; justify-content: flex-end; text-align: right; }
  .search-box { width: 100%; }
  .btn-primary-c { width: 100%; justify-content: center; }
}
@media (max-width: 480px) {
  .stats-grid { grid-template-columns: 1fr 1fr; }
}
</style>
@endpush

@section('content')

<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <defs>
        <symbol id="i-home" viewBox="0 0 24 24" fill="none"><path d="M9.02 2.84L4.04 6.74c-.68.54-1.17 1.71-1.17 2.58v7.04c0 1.83 1.49 3.34 3.32 3.34h11.62c1.83 0 3.32-1.49 3.32-3.33V9.4c0-.93-.53-2.07-1.23-2.6l-5.71-4.04c-1.01-.72-2.55-.69-3.54.06z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 17.5v-3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></symbol>
        <symbol id="i-search" viewBox="0 0 24 24" fill="none"><circle cx="11.5" cy="11.5" r="8.5" stroke="currentColor" stroke-width="1.6"/><path d="M21 21l-4.35-4.35" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></symbol>
        <symbol id="i-plus" viewBox="0 0 24 24" fill="none"><path d="M6 12h12M12 6v12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
        <symbol id="i-user-tag" viewBox="0 0 24 24" fill="none"><path d="M16.67 20.17v-1.5c0-2.07-1.68-3.75-3.75-3.75H5.42c-2.07 0-3.75 1.68-3.75 3.75v1.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9.17" cy="7.42" r="3.75" stroke="currentColor" stroke-width="1.6"/><path d="M22 20.17v-1.5c0-1.69-1.13-3.12-2.67-3.58M15.42 4.05a3.74 3.74 0 0 1 0 6.74" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-check" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-calendar" viewBox="0 0 24 24" fill="none"><path d="M8 2v3M16 2v3M3.5 9.09h17M22 19c0 .75-.21 1.46-.58 2.06a3.42 3.42 0 0 1-2.91 1.64H5.49C3.26 22.7 1.7 21.07 1.7 19V8.06c0-2.13 1.56-3.79 3.79-3.79h13.02c2.13 0 3.79 1.66 3.79 3.79V16" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="i-wallet" viewBox="0 0 24 24" fill="none"><path d="M20 7H5a2 2 0 0 1 0-4h13v4M20 7a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5M18 14h.01" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></symbol>
    </defs>
</svg>

<section class="stats-grid">
    <div class="stat-card fade-in d1">
        <div class="stat-top"><div class="stat-icon amber"><svg class="icon"><use href="#i-user-tag"/></svg></div></div>
        <div class="stat-label">Total de Profissionais</div>
        <div class="stat-value">{{ $stats['total'] ?? $barbeiros->total() }}</div>
        <div class="stat-sub">{{ $stats['ativos'] ?? 0 }} ativos na equipe</div>
    </div>
    <div class="stat-card fade-in d2">
        <div class="stat-top"><div class="stat-icon green"><svg class="icon"><use href="#i-check"/></svg></div></div>
        <div class="stat-label">Ativos</div>
        <div class="stat-value">{{ $stats['ativos'] ?? 0 }}</div>
        <div class="stat-sub">disponíveis para agendar</div>
    </div>
    <div class="stat-card fade-in d3">
        <div class="stat-top"><div class="stat-icon blue"><svg class="icon"><use href="#i-calendar"/></svg></div></div>
        <div class="stat-label">Agendamentos Hoje</div>
        <div class="stat-value">{{ $stats['agendamentos_hoje'] ?? 0 }}</div>
        <div class="stat-sub">na agenda do dia</div>
    </div>
    <div class="stat-card fade-in d4">
        <div class="stat-top"><div class="stat-icon purple"><svg class="icon"><use href="#i-wallet"/></svg></div></div>
        <div class="stat-label">Comissão Média</div>
        <div class="stat-value">{{ number_format($stats['comissao_media'] ?? $barbeiros->avg('comissao_percentual') ?? 0, 1) }}%</div>
        <div class="stat-sub">média da equipe</div>
    </div>
</section>

<section class="panel fade-in d5">
    <div class="panel-header">
        <div class="panel-title-wrap">
            <div class="panel-title-icon"><svg class="icon"><use href="#i-user-tag"/></svg></div>
            <div>
                <h2 class="panel-title">Lista de Profissionais</h2>
                <div class="panel-subtitle">Gerencie sua equipe</div>
            </div>
        </div>
    </div>

    <div class="toolbar">
        <div class="toolbar-spacer"></div>
        <div class="result-count" id="resultCount"><strong>{{ $barbeiros->total() }}</strong> de <strong>{{ $barbeiros->total() }}</strong> resultados</div>
    </div>

    <div class="table-wrap">
        <table class="appointments-table">
            <thead>
                <tr>
                    <th style="text-align:left;">Ações</th>
                    <th>Profissional</th>
                    <th>Contato</th>
                    <th>Unidades</th>
                    <th>Comissão</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody id="barbeirosBody">
                @forelse($barbeiros as $b)
                @php
                    $avClass = $avatarClasses[($b->id ?? 0) % 6];
                    $initials = getInitials($b->nome ?? '?');
                    $searchBlob = mb_strtolower(($b->nome ?? '') . ' ' . ($b->email ?? '') . ' ' . ($b->telefone ?? ''), 'UTF-8');
                @endphp
                <tr data-search="{{ e($searchBlob) }}">
                    <td data-label="Ações">
                        <div class="actions-cell">
                            <a href="{{ barbeiroRoute('barbeiros.edit', $b) }}" class="action-btn info"><span class="action-label">✏️ Editar</span></a>
                            @if($b->ativo)
                            <button type="button" onclick="alternarStatus('{{ barbeiroRoute('barbeiros.toggle', $b) }}')" class="action-btn danger"><span class="action-label">Desativar</span></button>
                            @else
                            <button type="button" onclick="alternarStatus('{{ barbeiroRoute('barbeiros.toggle', $b) }}')" class="action-btn success"><span class="action-label">Ativar</span></button>
                            @endif
                        </div>
                    </td>
                    <td data-label="Profissional">
                        <div class="client-cell">
                            <div class="client-avatar {{ $avClass }}">{{ $initials }}</div>
                            <div style="min-width:0;flex:1">
                                <div class="client-name">{{ $b->nome }}</div>
                                <div class="client-meta">#{{ $b->id }}</div>
                            </div>
                        </div>
                    </td>
                    <td data-label="Contato">
                        <div class="service-cell">
                            <div class="svc-name">{{ $b->email }}</div>
                            <div class="svc-meta">{{ $b->telefone ?? '—' }}</div>
                        </div>
                    </td>
                    <td data-label="Unidades">
                        @if(($b->barbearias ?? null) && $b->barbearias->count())
                            @foreach($b->barbearias as $unidade)
                            <span class="badge-c gold">{{ $unidade->nome }}</span>
                            @endforeach
                        @else
                        <span style="color:var(--text-muted)">—</span>
                        @endif
                    </td>
                    <td data-label="Comissão">
                        <div class="value-cell">{{ $b->comissao_percentual }}%</div>
                    </td>
                    <td data-label="Status">
                        @if($b->ativo)
                        <span class="status-badge status-completed">Ativo</span>
                        @else
                        <span class="status-badge status-canceled">Inativo</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align:center;padding:40px 22px;color:var(--text-muted);">Nenhum profissional cadastrado.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel-footer">
        <div class="result-info">Mostrando <strong id="showingCount">{{ $barbeiros->count() }}</strong> de <strong>{{ $barbeiros->total() }}</strong> profissionais</div>
        @if(method_exists($barbeiros, 'hasPages') && $barbeiros->hasPages())
        {{ $barbeiros->links() }}
        @endif
    </div>
</section>
@endsection

@push('scripts')
<script>
function alternarStatus(url) {
    $.ajax({
        url,
        method: 'POST',
        data: { _token: '{{ csrf_token() }}' },
        success: function(r) {
            Swal.fire({
                icon: 'success',
                title: r.message || 'Status atualizado!',
                timer: 1500,
                showConfirmButton: false
            }).then(() => location.reload());
        },
        error: function() {
            Swal.fire({ icon: 'error', title: 'Erro ao atualizar status', confirmButtonText: 'OK' });
        }
    });
}

(function() {
    const input = document.getElementById('searchInput');
    const total = {{ $barbeiros->total() }};
    function aplicaFiltro() {
        const q = (input?.value || '').toLowerCase().trim();
        const rows = [...document.querySelectorAll('#barbeirosBody tr[data-search]')];
        let shown = 0;
        rows.forEach(row => {
            const txt = (row.dataset.search || row.textContent.toLowerCase());
            const ok = !q || txt.includes(q);
            row.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        const sc = document.getElementById('showingCount');
        if (sc) sc.textContent = shown;
        const rc = document.getElementById('resultCount');
        if (rc) rc.innerHTML = '<strong>' + shown + '</strong> de <strong>' + total + '</strong> resultados';
    }
    input?.addEventListener('input', aplicaFiltro);
    document.addEventListener('keydown', function(e) {
        if ((e.metaKey || e.ctrlKey) && e.key === 'k') {
            e.preventDefault();
            input?.focus();
        }
    });
})();
</script>
@endpush
