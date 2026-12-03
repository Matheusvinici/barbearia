@php
    $isWeb = Auth::guard('web')->check();
    $user = $isWeb ? Auth::guard('web')->user() : Auth::guard('barbeiro')->user();
    $__tenant = request()->route('barbearia');
    $__tenantSlug = $__tenant ? $__tenant->slug : null;
    if (!function_exists('navRoute')) {
        function navRoute($name, $params = []) {
            $__tenantSlug = request()->route('barbearia')?->slug;
            return $__tenantSlug
                ? route('tenant.admin.' . $name, array_merge([$__tenantSlug], $params))
                : route('admin.' . $name, $params);
        }
    }
    if (!function_exists('barbeiroNavRoute')) {
        function barbeiroNavRoute($name, $params = []) {
            $__tenantSlug = request()->route('barbearia')?->slug;
            return $__tenantSlug
                ? route('tenant.barbeiro.' . $name, array_merge([$__tenantSlug], $params))
                : route('barbeiro.' . $name, $params);
        }
    }
    if (!function_exists('isActive')) {
        function isActive($patterns) {
            $path = request()->path();
            foreach ((array)$patterns as $p) {
                if (str_starts_with($path, $p)) return true;
            }
            return false;
        }
    }
@endphp


<div class="nav-section">
    <div class="nav-label">Geral</div>

    <a href="{{ $isWeb ? navRoute('dashboard') : barbeiroNavRoute('dashboard') }}" class="nav-item {{ isActive(['admin/dashboard', 'admin/home', 'barbeiro/dashboard', 'dashboard', 'home']) || request()->is('*/dashboard') ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
        <span>Painel Inicial</span>
    </a>

    @if($user && $user->can('agendamento.view'))
    <a href="{{ $isWeb ? navRoute('agendamentos.index') : barbeiroNavRoute('agendamentos.index') }}" class="nav-item {{ isActive(['admin/agendamentos', 'barbeiro/agendamentos']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <span>{{ $isWeb ? 'Agendamentos' : 'Meus Agendamentos' }}</span>
    </a>
    @endif

    @if($user->can('cliente.view'))
    <a href="{{ navRoute('clientes.index') }}" class="nav-item {{ isActive(['admin/clientes']) && !isActive(['admin/clientes-planos']) && !isActive(['admin/monitoramento']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <span>Clientes</span>
    </a>
    <a href="{{ navRoute('monitoramento.index') }}" class="nav-item {{ isActive(['admin/monitoramento']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/><line x1="12" y1="2" x2="12" y2="5"/><line x1="12" y1="19" x2="12" y2="22"/><line x1="2" y1="12" x2="5" y2="12"/><line x1="19" y1="12" x2="22" y2="12"/></svg>
        <span>Monitoramento</span>
    </a>
    @endif

    @if($user->can('barbeiro.view'))
    <a href="{{ navRoute('barbeiros.index') }}" class="nav-item {{ isActive(['admin/barbeiros']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <span>Profissionais</span>
    </a>
    @endif

    @if($user->can('servico.view'))
    <a href="{{ navRoute('servicos.index') }}" class="nav-item {{ isActive(['admin/servicos']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
        <span>Serviços</span>
    </a>
    @endif

    @if($user->can('bloqueio.view'))
    <a href="{{ $isWeb ? navRoute('bloqueios.index') : barbeiroNavRoute('bloqueios.index') }}" class="nav-item {{ isActive(['admin/bloqueios', 'barbeiro/bloqueios']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        <span>Bloqueios</span>
    </a>
    @endif
</div>

@if($isWeb && $user->can('cliente.view'))
<div class="nav-section">
    <div class="nav-label">Lembretes</div>
    <a href="{{ navRoute('lembretes.index') }}" class="nav-item {{ isActive(['admin/lembretes']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v10H4V12"/><rect x="2" y="7" width="20" height="5" rx="1"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>
        <span>Aniversariantes</span>
    </a>
</div>
@endif

@if($user->can('produto.view') || $user->can('venda.view'))
<div class="nav-section">
    <div class="nav-label">Vendas</div>

    @if($user->can('venda.view'))
    <a href="{{ $isWeb ? navRoute('vendas.index') : barbeiroNavRoute('vendas.index') }}" class="nav-item {{ isActive(['admin/vendas', 'barbeiro/vendas']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5c0-1.1.9-2 2-2h12c1.1 0 2 .9 2 2v15.5l-2.5-1.5L15 20.5 12.5 19 10 20.5 7.5 19 5 20.5 4 19.5V5z"/><path d="M8 8h8M8 11.5h8M8 15h5"/></svg>
        <span>Vendas</span>
    </a>
    @endif

    @if($user->can('produto.view'))
    <a href="{{ $isWeb ? navRoute('produtos.index') : barbeiroNavRoute('produtos.index') }}" class="nav-item {{ isActive(['admin/produtos', 'barbeiro/produtos']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="M3.29 7L12 12l8.71-5M12 22V12"/></svg>
        <span>Produtos</span>
    </a>
    @endif
</div>
@endif

@if($user->can('despesa.view') || $user->can('caixa.view') || $user->can('relatorio.view'))
<div class="nav-section">
    <div class="nav-label">Financeiro</div>

    @if($user->can('despesa.view'))
    <a href="{{ navRoute('despesas.index') }}" class="nav-item {{ isActive(['admin/despesas']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        <span>Despesas</span>
    </a>
    @endif

    @if($user->can('despesa.view') || $user->can('caixa.view'))
    <a href="{{ navRoute('caixa.index') }}" class="nav-item {{ isActive(['admin/caixa']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/><path d="M8 14h.01"/><path d="M16 14h.01"/></svg>
        <span>Caixa</span>
    </a>
    @endif

    @if($user->can('relatorio.view'))
    <a href="{{ navRoute('relatorios.index') }}" class="nav-item {{ isActive(['admin/relatorios']) && !isActive(['admin/relatorios/planos', 'admin/relatorios/previsao', 'admin/relatorios/servicos']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
        <span>Relatórios</span>
    </a>
    <a href="{{ navRoute('relatorios.planos') }}" class="nav-item {{ isActive(['admin/relatorios/planos']) ? 'active' : '' }}" style="padding-left: 48px; font-size: 13px;">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7l8.7 5 8.7-5M12 22V12"/></svg>
        <span>Rel. Planos</span>
    </a>
    <a href="{{ navRoute('relatorios.previsao') }}" class="nav-item {{ isActive(['admin/relatorios/previsao']) ? 'active' : '' }}" style="padding-left: 48px; font-size: 13px;">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <span>Previsão</span>
    </a>
    @endif
</div>
@endif

@if($user->can('configuracao.edit') || $user->can('plano.view') || $user->can('role.view') || $user->can('barbearia.view'))
<div class="nav-section">
    <div class="nav-label">Configurações</div>

    @if($user->can('configuracao.edit'))
    <a href="{{ navRoute('configuracoes.index') }}" class="nav-item {{ isActive(['admin/configuracoes']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
        <span>Configurações</span>
    </a>
    @endif

    @if($user->can('plano.view'))
    <a href="{{ navRoute('planos.index') }}" class="nav-item {{ isActive(['admin/planos']) && !isActive(['admin/clientes-planos']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>
        <span>Planos</span>
    </a>
    <a href="{{ navRoute('clientes-planos.index') }}" class="nav-item {{ isActive(['admin/clientes-planos']) && !isActive(['admin/clientes-planos/dashboard']) ? 'active' : '' }}" style="padding-left: 48px; font-size: 13px;">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M16 11h4M19 8v6"/></svg>
        <span>Clientes-Planos</span>
    </a>
    <a href="{{ navRoute('clientes-planos.dashboard') }}" class="nav-item {{ isActive(['admin/clientes-planos/dashboard']) ? 'active' : '' }}" style="padding-left: 48px; font-size: 13px;">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
        <span>Dashboard Cotas</span>
    </a>
    @endif

    @if(!$__tenantSlug)
    <a href="{{ route('admin.users.index') }}" class="nav-item {{ isActive(['admin/users']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <span>Usuários</span>
    </a>
    <a href="{{ route('admin.roles.index') }}" class="nav-item {{ isActive(['admin/roles']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        <span>Papéis</span>
    </a>
    @endif

    @if($user->can('barbearia.view'))
    <a href="{{ route('admin.barbearias.index') }}" class="nav-item {{ isActive(['admin/barbearias']) ? 'active' : '' }}">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        <span>Barbearias</span>
    </a>
    @endif
</div>
@endif
