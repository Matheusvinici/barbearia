@php
if (!function_exists('hubRoute')) {
    function hubRoute($name, $params = []) {
        if (request()->route('barbearia')) {
            return route('tenant.admin.' . $name, array_merge([request()->route('barbearia')->slug], $params));
        }
        return route('admin.' . $name, $params);
    }
}
$hubAtivo = str(request()->route()?->getName() ?? '')->afterLast('.')->toString();
$hubCards = [
    ['suf' => 'index', 'titulo' => 'Financeiro', 'desc' => 'Entradas, saídas e saldo do mês', 'icon' => 'fa-wallet', 'cor' => '#198754'],
    ['suf' => 'planos', 'titulo' => 'Planos', 'desc' => 'Pendente, pago, ativos e previsão', 'icon' => 'fa-box-open', 'cor' => '#0d6efd'],
    ['suf' => 'previsao', 'titulo' => 'Previsão do mês', 'desc' => 'Orçamento + taxas do mês', 'icon' => 'fa-calendar-check', 'cor' => '#6f42c1'],
    ['suf' => 'servicos', 'titulo' => 'Serviços', 'desc' => 'Qtd e receita por serviço', 'icon' => 'fa-scissors', 'cor' => '#fd7e14'],
];
@endphp
@push('styles')
<style>
.hub-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 1.5rem; }
@media (max-width: 1100px) { .hub-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 640px) { .hub-grid { grid-template-columns: repeat(2, 1fr); } }
.hub-card { display: flex; align-items: center; gap: 12px; background: var(--card-solid); border: 2px solid var(--border); border-radius: 14px; padding: 12px 14px; text-decoration: none; color: inherit; transition: all 180ms; }
.hub-card:hover { border-color: var(--accent); color: inherit; transform: translateY(-2px); box-shadow: 0 8px 20px -10px rgba(0,0,0,.35); }
.hub-card.ativo { border-color: var(--accent); background: var(--accent-glow); }
.hub-card .hi { width: 40px; height: 40px; border-radius: 11px; display: grid; place-items: center; flex-shrink: 0; color: #fff; font-size: 16px; }
.hub-card .ht { font-size: 13.5px; font-weight: 800; line-height: 1.2; }
.hub-card .hd { font-size: 11px; color: var(--text-muted); line-height: 1.3; }
</style>
@endpush
<div class="hub-grid">
    @foreach($hubCards as $h)
    <a href="{{ hubRoute('relatorios.' . $h['suf']) }}" class="hub-card {{ $hubAtivo === $h['suf'] ? 'ativo' : '' }}">
        <span class="hi" style="background:{{ $h['cor'] }}"><i class="fas {{ $h['icon'] }}"></i></span>
        <span><span class="ht d-block">{{ $h['titulo'] }}</span><span class="hd d-block">{{ $h['desc'] }}</span></span>
    </a>
    @endforeach
</div>
