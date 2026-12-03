@extends('layouts.app')
@section('title', 'Vínculo de Planos')
@section('breadcrumb', 'Clientes Planos')

@php
$__tenantLive = request()->route('barbearia');
$slug = $__tenantLive?->slug;
$storeRoute = $slug ? route('tenant.admin.clientes-planos.store', $slug) : route('admin.clientes-planos.store');
$dashRoute = $slug ? route('tenant.admin.clientes-planos.dashboard', $slug) : route('admin.clientes-planos.dashboard');
$livewireBarbeariaId = $__tenantLive?->id;
$livewireTenantIds = $__tenantLive?->tenantTreeIds() ?? [];
@endphp

@section('content')
<div class="row mb-3">
    <div class="col-md-12 d-flex gap-2">
        <a href="{{ $dashRoute }}" class="btn btn-info"><i class="fas fa-chart-bar"></i> Dashboard de Cotas</a>
        @if($slug)
        <a href="{{ route('admin.clientes-planos.index') }}" class="btn btn-outline-secondary">Ver Global</a>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Vincular Cliente a Plano</h5>
        <small class="text-muted">Defina cota, validade e pagamento — pagamento entra no Caixa automaticamente</small>
    </div>
    <div class="card-body">
        <form action="{{ $storeRoute }}" method="POST" id="formVincular">
            @csrf
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label>Cliente * <span class="text-muted" style="font-weight:normal">(busque por nome ou telefone)</span></label>
                    @livewire('admin.buscar-cliente', ['barbearia_id' => $livewireBarbeariaId, 'tenantIds' => $livewireTenantIds])
                    @error('cliente_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
                </div>
                <div class="col-md-3 mb-3">
                    <label>Plano * <span class="text-muted" style="font-weight:normal">(busque por nome)</span></label>
                    @livewire('admin.buscar-plano')
                    @error('plano_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
                    <small id="planoQuotasHelp" class="text-muted"></small>
                </div>
                <div class="col-md-2 mb-3">
                    <label>Data Início *</label>
                    <input type="date" name="data_inicio" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="col-md-3 mb-3">
                    <label>Validade (Vencimento)</label>
                    <input type="date" name="vencimento" class="form-control" placeholder="Expira em...">
                    <small class="text-muted">Campo Fim = Vencimento</small>
                    <input type="hidden" name="data_fim" id="data_fim_hidden">
                </div>
            </div>
            <div class="row">
                <div class="col-md-2 mb-3">
                    <label>Valor Pago</label>
                    <input type="number" step="0.01" name="valor_pago" id="valorPago" class="form-control" placeholder="0,00">
                </div>
                <div class="col-md-2 mb-3">
                    <label>Forma Pgto</label>
                    <select name="forma_pagamento" class="form-control">
                        <option value="">Selecione...</option>
                        <option value="Dinheiro">Dinheiro</option>
                        <option value="Pix">Pix</option>
                        <option value="Cartão de Crédito">Cartão de Crédito</option>
                        <option value="Cartão de Débito">Cartão de Débito</option>
                        <option value="Boleto">Boleto</option>
                        <option value="Outro">Outro</option>
                    </select>
                </div>
                <div class="col-md-2 mb-3 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input type="checkbox" name="pago" value="1" id="pagoCheck" class="form-check-input">
                        <label for="pagoCheck" class="form-check-label fw-bold">Pago? (lança no Caixa)</label>
                    </div>
                </div>
                <div class="col-md-2 mb-3">
                    <label>CPF</label>
                    <input type="text" name="cpf" class="form-control" placeholder="000.000.000-00">
                </div>
                <div class="col-md-4 mb-3">
                    <label>Observações</label>
                    <input type="text" name="observacoes" class="form-control" placeholder="Obs...">
                </div>
            </div>
            <div class="row">
                <div class="col-12 mb-2">
                    <div id="cotasPreview" class="alert alert-light border small" style="display:none"></div>
                </div>
                <div class="col-md-2 ms-auto mb-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-link"></i> Vincular</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Vínculos Atuais (ativos)</h5>
        <small class="text-muted">Só o plano vigente · histórico no botão <i class="fas fa-history"></i> · cotas / agendamentos / caixa</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover mb-0" style="font-size:13px">
            <thead><tr><th>Cliente</th><th>Plano</th><th>Cotas (atual)</th><th>Validade</th><th>Pago / Caixa</th><th style="width:210px">Ações</th></tr></thead>
            <tbody>
                @forelse($vinculos as $v)
                @php
                    $validade = $v->vencimento ?? $v->data_fim;
                    $dias = $validade ? $v->dias_para_vencer : null;
                    // Exibição clara: usadas / contratadas + restantes (evita ler "4/4 restantes" como "tudo usado")
                    $cotasTxt = $v->total_usada . '/' . $v->total_contratada . ' usadas · ' . $v->total_restante . ' rest.';
                    $badgeVal = '';
                    if ($validade) {
                        if ($v->expirado) $badgeVal = '<span class="badge bg-danger">Vencido '. $validade->format('d/m/Y') .'</span>';
                        elseif ($dias !== null && $dias <= 7) $badgeVal = '<span class="badge bg-warning text-dark">'.$dias.'d p/ vencer ('.$validade->format('d/m/Y').')</span>';
                        else $badgeVal = '<span class="badge bg-success">Até '.$validade->format('d/m/Y').'</span>';
                    } else $badgeVal = '<span class="badge bg-secondary">Sem validade</span>';
                    $renewRoute = $slug ? route('tenant.admin.clientes-planos.renew', [$slug, $v]) : route('admin.clientes-planos.renew', $v);
                    $fichaRoute = $slug ? route('tenant.admin.clientes-planos.ficha', [$slug, $v]) : route('admin.clientes-planos.ficha', $v);
                    $validadeStr = ($v->vencimento ?? $v->data_fim)?->format('Y-m-d') ?? '';
                    $inicioStr = $v->data_inicio?->format('Y-m-d') ?? '';
                    $saldo = $v->saldo;
                    $temBonus = collect($v->getBonusQuotasArray())->sum() > 0;
                    $pagarRoute = $slug ? route('tenant.admin.clientes-planos.pagar', [$slug, $v]) : route('admin.clientes-planos.pagar', $v);
                    $contratado = (float) ($v->valor_total ?? $v->plano->valor ?? 0);
                    $falta = max(0, $contratado - (float) ($v->valor_pago ?? 0));
                @endphp
                <tr>
                    <td>
                        <strong>{{ $v->cliente->nome }}</strong><br>
                        <small class="text-muted">{{ $v->cliente->telefone }} @if($v->cpf) · {{ $v->cpf }} @endif</small>
                    </td>
                    <td>
                        <strong>{{ $v->plano->nome }}</strong><br>
                        <small class="text-muted">R$ {{ number_format($v->plano->valor, 2, ',', '.') }} @if($v->valor_pago) · pago R$ {{ number_format($v->valor_pago, 2, ',', '.') }} @endif</small>
                        @if((float)($v->debito_transferido ?? 0) > 0)<br><small class="badge bg-warning text-dark">+R$ {{ number_format((float)$v->debito_transferido, 2, ',', '.') }} débito anterior</small>@endif
                        @if($v->forma_pagamento) <br><small class="badge bg-light text-dark border">{{ $v->forma_pagamento }}</small> @endif
                    </td>
                    <td>
                        <span class="badge {{ $v->total_restante>0 ? 'bg-success' : 'bg-danger' }}">{{ $cotasTxt }}</span>
                        @if($temBonus)
                            @php $bonusTotal = collect($v->getBonusQuotasArray())->sum(); $baseTotal = $v->total_contratada - $bonusTotal; @endphp
                            <br><small class="text-info">base {{ $baseTotal }} + bônus {{ $bonusTotal }} = {{ $v->total_contratada }}</small>
                        @endif
                        <button class="btn btn-xs btn-outline-secondary ms-1" style="font-size:10px;padding:1px 5px" onclick="toggleCotas({{ $v->id }})">detalhe</button>
                        <div id="cotas-{{ $v->id }}" style="display:none;margin-top:6px">
                            @foreach($saldo as $s)
                                @php $nomeServ = $v->plano->quotas->where('servico_id', $s['servico_id'])->first()?->servico->nome ?? ('Serv#'.$s['servico_id']); @endphp
                                <div style="font-size:11px">{{ $nomeServ }}:
                                    <strong>{{ $s['usada'] }}/{{ $s['contratada'] }}</strong> usados
                                    @if(($s['bonus'] ?? 0) > 0) <span class="badge bg-info text-dark">base {{ $s['base'] }} + bônus {{ $s['bonus'] }}</span> @endif
                                    · <span class="{{ $s['restante']>0?'text-success':'text-danger' }}">{{ $s['restante'] }} restantes</span></div>
                            @endforeach
                            <small class="text-muted">Total usado: {{ $v->total_usada }}/{{ $v->total_contratada }} · {{ $v->usos->count() }} agto(s) vinculado(s)</small>
                            @if($v->usos->count())
                            <div class="mt-1" style="font-size:11px">
                                @foreach($v->usos->take(5) as $u)
                                <div>• {{ $u->servico->nome ?? 'Serviço' }} — Agto #{{ $u->agendamento_id }} {{ $u->agendamento?->data?->format('d/m/Y') }} {{ $u->agendamento?->hora_inicio?->format('H:i') }} ({{ $u->agendamento?->barbeiro->nome ?? '-' }})</div>
                                @endforeach
                                @if($v->usos->count() > 5) <small class="text-muted">+ {{ $v->usos->count()-5 }} uso(s)… ver histórico</small> @endif
                            </div>
                            @endif
                        </div>
                    </td>
                    <td>{!! $badgeVal !!} @if($dias!==null && !$v->expirado)<br><small class="text-muted">{{ $dias }} dia(s) restantes</small>@endif</td>
                    <td>
                        @php
                            $pagoValor = (float) ($v->valor_pago ?? 0);
                            // "Pago" exige a flag + nada faltando; sem flag sempre aparece pendente/parcial
                            $badgePgto = ($v->pago && $falta <= 0.009)
                                ? '<span class="badge bg-success">✓ Pago</span>'
                                : ($falta > 0.009
                                    ? ($pagoValor > 0.009
                                        ? '<span class="badge bg-warning text-dark">Parcial</span>'
                                        : '<span class="badge bg-danger">Pendente</span>')
                                    : '<span class="badge bg-warning text-dark">Pendente</span>');
                        @endphp
                        {!! $badgePgto !!}
                        <br><small class="text-muted">R$ {{ number_format($pagoValor, 2, ',', '.') }}/R$ {{ number_format($contratado, 2, ',', '.') }}</small>
                        @if($falta > 0.009)
                            <br><strong class="text-danger" style="font-size:12px">Falta R$ {{ number_format($falta, 2, ',', '.') }}</strong>
                        @elseif(!$v->pago && $pagoValor > 0.009)
                            <br><strong class="text-warning" style="font-size:12px">Aguardando confirmação</strong>
                        @else
                            @if($v->pago_em)<br><small class="text-muted">{{ $v->pago_em->format('d/m/Y H:i') }}</small>@endif
                        @endif
                        <div class="pagar-btns">
                            <button type="button" class="btn btn-sm btn-success btn-pagar"
                                title="Receber valor (parcial ou total — cada pagamento entra no Caixa)"
                                data-cliente="{{ $v->cliente->nome }}"
                                data-plano="{{ $v->plano->nome }}"
                                data-total="{{ $contratado }}"
                                data-pago="{{ $pagoValor }}"
                                data-falta="{{ $falta }}"
                                data-pagar-url="{{ $pagarRoute }}">
                                <i class="fas fa-hand-holding-usd"></i> Receber
                            </button>
                            @if($falta > 0.009)
                            <form action="{{ $pagarRoute }}" method="POST" class="d-inline" onsubmit="return confirmarQuitacao(this, '{{ addslashes($v->cliente->nome) }}', '{{ number_format($falta, 2, ',', '.') }}')">
                                @csrf
                                <input type="hidden" name="valor" value="{{ number_format($falta, 2, '.', '') }}">
                                <input type="hidden" name="forma_pagamento" value="{{ $v->forma_pagamento ?: 'Dinheiro' }}">
                                <button type="submit" class="btn btn-sm btn-outline-success" title="Quitar tudo de uma vez (R$ {{ number_format($falta, 2, ',', '.') }})">
                                    <i class="fas fa-check"></i> Quitar
                                </button>
                            </form>
                            @elseif(!$v->pago && $pagoValor > 0.009)
                            <form action="{{ $pagarRoute }}" method="POST" class="d-inline" onsubmit="return confirmarRecebimento(this, '{{ addslashes($v->cliente->nome) }}', '{{ number_format($pagoValor, 2, ',', '.') }}')">
                                @csrf
                                <input type="hidden" name="confirmar" value="1">
                                <button type="submit" class="btn btn-sm btn-outline-primary" title="Confirmar recebimento de R$ {{ number_format($pagoValor, 2, ',', '.') }} (lança no Caixa e marca como pago)">
                                    <i class="fas fa-check-double"></i> Confirmar R$
                                </button>
                            </form>
                            @endif
                        </div>
                        @if($v->forma_pagamento)<br><small class="badge bg-light text-dark border mt-1">{{ $v->forma_pagamento }}</small>@endif
                        @if($v->caixaMovimentacoes->count())
                            <br><small class="text-success"><i class="fas fa-cash-register"></i> Caixa {{ $v->caixaMovimentacoes->first()->caixa?->data?->format('d/m/Y') ?? '' }} · #{{ $v->caixaMovimentacoes->first()->caixa_id }}</small>
                        @else
                            <br><small class="text-muted"><i class="fas fa-cash-register"></i> sem mov. no caixa</small>
                        @endif
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-1 acoes-planos">
                            <button type="button" class="btn btn-sm btn-success btn-renovar"
                                title="Renovar: encerra atual, cria novo período (nova data / trocar plano). Cotas restantes podem ser somadas."
                                data-id="{{ $v->id }}"
                                data-cliente="{{ $v->cliente->nome }}"
                                data-cliente-id="{{ $v->cliente_id }}"
                                data-plano-id="{{ $v->plano_id }}"
                                data-plano-nome="{{ $v->plano->nome }}"
                                data-validade="{{ $validadeStr }}"
                                data-inicio="{{ $inicioStr }}"
                                data-valor="{{ (float)($v->plano->valor ?? 0) }}"
                                data-debito="{{ number_format(max(0, (float)(($v->valor_total ?? $v->plano->valor) ?? 0) - (float)($v->valor_pago ?? 0)), 2, '.', '') }}"
                                data-forma="{{ $v->forma_pagamento ?? '' }}"
                                data-renew-url="{{ $renewRoute }}"
                                data-restantes='@json($saldo->mapWithKeys(fn($s) => [$s["servico_id"] => ["nome" => $v->plano->quotas->where("servico_id", $s["servico_id"])->first()?->servico->nome ?? ("Serv#".$s["servico_id"]), "restante" => $s["restante"]]]))'>
                                <i class="fas fa-sync-alt"></i> Renovar
                            </button>
                            <a href="{{ $fichaRoute }}" class="btn btn-sm btn-info"
                                title="Abrir ficha: resumo, cadeia de renovações, dar baixa, realizar atendimento, atendimentos e pagamentos">
                                <i class="fas fa-history"></i> Histórico
                            </a>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">Nenhum vínculo ativo — vincule um cliente acima ou veja o histórico pelo cliente.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>
    @if($vinculos->hasPages())<div class="card-footer">{{ $vinculos->links() }}</div>@endif
</div>

{{-- Modal Renovação de Plano --}}
<div class="modal fade" id="modalRenovar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formRenovar" method="POST" action="">
            @csrf
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-sync-alt"></i> Renovar plano — <span id="renovarClienteNome"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small mb-3" id="renovarResumo"></div>
                    <div class="mb-3">
                        <label class="form-label">Plano * <span class="text-muted" style="font-weight:normal">(pode trocar na renovação)</span></label>
                        <select name="plano_id" id="renovarPlanoId" class="form-control" required>
                            @foreach($planos as $p)
                            <option value="{{ $p->id }}" data-valor="{{ $p->valor }}">{{ $p->nome }} - R$ {{ number_format($p->valor, 2, ',', '.') }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted">Pode manter o mesmo ou trocar de plano.</small>
                    </div>
                    <div class="alert alert-warning small mb-3">
                        <div class="form-check">
                            <input type="checkbox" name="somar_cotas" value="1" id="renovarSomar" class="form-check-input" checked>
                            <label for="renovarSomar" class="form-check-label fw-bold">Somar cotas restantes do plano atual no novo vínculo</label>
                        </div>
                        <div id="renovarRestantes" class="mt-2"></div>
                    </div>
                    <div class="alert alert-danger small mb-3" id="renovarDebitoBox" style="display:none">
                        <div class="form-check">
                            <input type="checkbox" name="transferir_debito" value="1" id="renovarDebito" class="form-check-input" checked onchange="atualizarNovoTotal()">
                            <label for="renovarDebito" class="form-check-label fw-bold">Transferir débito anterior (<span id="renovarDebitoValor"></span>) para o novo vínculo</label>
                        </div>
                        <small class="text-muted">O débito soma ao preço do plano — é o <strong>novo valor a ser pago</strong>.</small>
                    </div>
                    <div class="alert alert-success small mb-3">Novo total a pagar: <strong id="renovarNovoTotal">—</strong></div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label">Novo início *</label>
                            <input type="date" name="data_inicio" id="renovarInicio" class="form-control" required>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label">Novo vencimento *</label>
                            <input type="date" name="vencimento" id="renovarVencimento" class="form-control" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label">Valor pago</label>
                            <input type="number" step="0.01" min="0" name="valor_pago" id="renovarValor" class="form-control" placeholder="0,00">
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label">Forma pagamento</label>
                            <select name="forma_pagamento" id="renovarForma" class="form-control">
                                <option value="">Selecione...</option>
                                <option value="Dinheiro">Dinheiro</option>
                                <option value="Pix">Pix</option>
                                <option value="Cartão de Crédito">Cartão de Crédito</option>
                                <option value="Cartão de Débito">Cartão de Débito</option>
                                <option value="Boleto">Boleto</option>
                                <option value="Outro">Outro</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <div class="form-check mt-4">
                                <input type="checkbox" name="pago" value="1" id="renovarPago" class="form-check-input" checked>
                                <label for="renovarPago" class="form-check-label fw-bold">Pago? (lança no Caixa)</label>
                            </div>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label">Observações</label>
                            <input type="text" name="observacoes" id="renovarObs" class="form-control" placeholder="Renovação...">
                        </div>
                    </div>
                    <small class="text-muted">Ao confirmar: o vínculo atual vai para o <strong>Histórico</strong> (desativado, com cotas, agendamentos e caixa preservados) e um novo vínculo <strong>ativo</strong> é criado. Se marcado <strong>Pago</strong>, o valor entra no <strong>Caixa/Financeiro</strong> automaticamente.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-sync-alt"></i> Confirmar renovação</button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- Modal Pagar (total ou parcial) --}}
<div class="modal fade" id="modalPagar" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formPagar" method="POST" action="">
            @csrf
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-dollar-sign"></i> Pagar plano — <span id="pagarClienteNome"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small mb-3" id="pagarResumo"></div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label">Valor a pagar R$ *</label>
                            <input type="number" step="0.01" min="0.01" name="valor" id="pagarValor" class="form-control" required>
                            <small class="text-muted">Pode ser parcial — cada pagamento entra no Caixa.</small>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label">Forma pagamento</label>
                            <select name="forma_pagamento" id="pagarForma" class="form-control">
                                <option value="">Selecione...</option>
                                <option value="Dinheiro">Dinheiro</option>
                                <option value="Pix">Pix</option>
                                <option value="Cartão de Crédito">Cartão de Crédito</option>
                                <option value="Cartão de Débito">Cartão de Débito</option>
                                <option value="Boleto">Boleto</option>
                                <option value="Outro">Outro</option>
                            </select>
                        </div>
                    </div>
                    <small class="text-muted">Ao quitar o total, o vínculo passa a <strong>Pago</strong> automaticamente.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-dollar-sign"></i> Confirmar pagamento</button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('styles')
<style>
.pagar-btns { display: flex; gap: 6px; margin-top: 6px; flex-wrap: wrap; }
.pagar-btns .btn { flex: 1 1 auto; white-space: nowrap; }
.acoes-planos .btn { white-space: nowrap; }
@media (max-width: 768px) {
    .pagar-btns { flex-direction: column; }
    .pagar-btns .btn, .pagar-btns form { width: 100%; }
    .pagar-btns form .btn { width: 100%; }
    .acoes-planos { flex-direction: column; align-items: stretch; }
    .acoes-planos .btn, .acoes-planos a.btn { width: 100%; justify-content: center; }
}
</style>
@endpush

@push('scripts')
<script>
function confirmarQuitacao(form, nome, valor) {
    if (typeof Swal === 'undefined') return confirm('Quitar R$ ' + valor + ' de ' + nome + '?');
    Swal.fire({
        title: 'Quitar plano?',
        html: 'Confirmar quitação de <strong>R$ ' + valor + '</strong> de <strong>' + nome + '</strong>?<br><small class="text-muted">O valor entra no Caixa.</small>',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#198754',
        cancelButtonText: 'Voltar',
        confirmButtonText: 'Sim, quitar'
    }).then((r) => { if (r.isConfirmed) form.submit(); });
    return false;
}
function confirmarRecebimento(form, nome, valor) {
    if (typeof Swal === 'undefined') return confirm('Confirmar recebimento de R$ ' + valor + ' de ' + nome + '? (lança no Caixa)');
    Swal.fire({
        title: 'Confirmar recebimento?',
        html: 'O valor de <strong>R$ ' + valor + '</strong> de <strong>' + nome + '</strong> já está registrado como pago.<br><small class="text-muted">Ao confirmar, entra no Caixa agora e o vínculo passa a Pago.</small>',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#0d6efd',
        cancelButtonText: 'Voltar',
        confirmButtonText: 'Sim, confirmar'
    }).then((r) => { if (r.isConfirmed) form.submit(); });
    return false;
}
function toggleCotas(id){ var el=document.getElementById('cotas-'+id); if(el) el.style.display = el.style.display==='none'?'block':'none'; }
var planosQuotas = @json($planos->load('quotas.servico')->mapWithKeys(fn($p)=>[$p->id => $p->quotas->map(fn($q)=>['servico'=>$q->servico->nome,'qtd'=>$q->quantidade])->values()]));
function atualizarPlanoPreview(planoId, valor){
    if(valor){ document.getElementById('valorPago').value = parseFloat(valor).toFixed(2); }
    var quotas = planosQuotas[planoId] || [];
    var help = document.getElementById('planoQuotasHelp');
    var preview = document.getElementById('cotasPreview');
    if(quotas.length){
        help.textContent = quotas.map(q=> q.servico+': '+q.qtd).join(' | ');
        preview.style.display='block';
        preview.innerHTML = '<strong>Cotas inclusas:</strong><br>' + quotas.map(q=> q.servico+': <b>'+q.qtd+'x</b>').join('<br>');
    } else {
        if(planoId){ help.textContent='Sem cotas cadastradas'; preview.style.display='none'; }
        else { help.textContent=''; preview.style.display='none'; }
    }
}
// Suporte legacy select (se existir)
document.getElementById('planoSelect')?.addEventListener('change', function(){
    var opt = this.options[this.selectedIndex];
    atualizarPlanoPreview(this.value, opt?.dataset?.valor);
});
// Livewire: escuta seleção do plano
document.addEventListener('livewire:init', () => {
    if(window.Livewire){
        Livewire.on('plano-selecionado', (data) => {
            const planoId = data.planoId ?? data[0]?.planoId;
            const valor = data.valor ?? data[0]?.valor;
            atualizarPlanoPreview(planoId, valor);
        });
    }
});
// Polling fallback para hidden input plano_id (Livewire atualiza via AJAX)
let lastPlanoId = document.querySelector('input[name="plano_id"]')?.value || '';
setInterval(()=>{
    const el = document.querySelector('input[name="plano_id"]');
    if(!el) return;
    if(el.value !== lastPlanoId){
        lastPlanoId = el.value;
        if(lastPlanoId){
            // tenta achar valor via planosQuotas ou via dataset
            let valor = null;
            // procura no json de planos (precisa valor também)
            const planosValores = @json($planos->pluck('valor','id'));
            valor = planosValores[lastPlanoId] ?? null;
            atualizarPlanoPreview(lastPlanoId, valor);
        } else {
            atualizarPlanoPreview('', null);
        }
    }
}, 400);
document.querySelector('input[name="vencimento"]')?.addEventListener('change', function(){ document.getElementById('data_fim_hidden').value = this.value; });

function fmtBR(iso){ if(!iso) return '—'; const parts = String(iso).split('-'); if(parts.length!==3) return iso; return `${parts[2]}/${parts[1]}/${parts[0]}`; }
function addDays(iso, n){ const d = new Date(iso+'T12:00:00'); d.setDate(d.getDate()+n); return d.toISOString().slice(0,10); }
function hojeISO(){ return new Date().toISOString().slice(0,10); }
function mostrarModalRenovar(){
    const el = document.getElementById('modalRenovar');
    if(!el) return;
    if(window.bootstrap && bootstrap.Modal){
        const m = bootstrap.Modal.getOrCreateInstance ? bootstrap.Modal.getOrCreateInstance(el) : new bootstrap.Modal(el);
        m.show();
    } else if(window.$ && $.fn && $.fn.modal){
        $('#modalRenovar').modal('show');
    } else {
        el.style.display = 'block'; el.classList.add('show');
    }
}
function renovPlanoValorAtual(){
    const sel = document.getElementById('renovarPlanoId');
    const o = sel ? sel.options[sel.selectedIndex] : null;
    return o ? parseFloat(o.dataset.valor || 0) : 0;
}
function atualizarNovoTotal(){
    const box = document.getElementById('renovarDebitoBox');
    const chk = document.getElementById('renovarDebito');
    const debito = parseFloat(box?.dataset.debito || 0) || 0;
    const incluir = !!(chk && chk.checked && debito > 0);
    const total = renovPlanoValorAtual() + (incluir ? debito : 0);
    const el = document.getElementById('renovarNovoTotal');
    if(el) el.textContent = 'R$ ' + total.toFixed(2).replace('.', ',');
    return total;
}
function abrirRenovacao(v){
    v = v || {};
    const form = document.getElementById('formRenovar');
    if(!form) return;
    form.action = v.renewUrl || v.renew_url || '';
    document.getElementById('renovarClienteNome').textContent = (v.cliente || '') + ' (' + (v.plano_nome || v.planoNome || '') + ')';
    const sel = document.getElementById('renovarPlanoId');
    if(v.plano_id && sel.querySelector(`option[value="${v.plano_id}"]`)) sel.value = v.plano_id;
    // Débito anterior: oferece transferência para o novo total
    const debito = parseFloat(v.debito || 0) || 0;
    const box = document.getElementById('renovarDebitoBox');
    if(box){
        box.dataset.debito = debito;
        box.style.display = debito > 0.009 ? '' : 'none';
        document.getElementById('renovarDebitoValor').textContent = 'R$ ' + debito.toFixed(2).replace('.', ',');
        document.getElementById('renovarDebito').checked = debito > 0.009;
    }
    // Início sugerido: dia seguinte à validade se ainda vigente, senão hoje
    let inicio = hojeISO();
    if(v.validade && v.validade >= inicio){ inicio = addDays(v.validade, 1); }
    // Duração anterior (fallback 30d) para sugerir vencimento
    let duracao = 30;
    if(v.inicio && v.validade){
        const d1 = new Date(v.inicio+'T12:00:00'), d2 = new Date(v.validade+'T12:00:00');
        if(!isNaN(d1) && !isNaN(d2)) duracao = Math.max(1, Math.round((d2 - d1) / 86400000));
    }
    const venc = addDays(inicio, duracao);
    document.getElementById('renovarInicio').value = inicio;
    document.getElementById('renovarVencimento').value = venc;
    document.getElementById('renovarInicio').onchange = function(){ if(this.value) document.getElementById('renovarVencimento').value = addDays(this.value, duracao); };
    const opt = sel.options[sel.selectedIndex];
    const valorBase = (v.valor !== undefined && v.valor !== '' && v.valor !== null) ? v.valor : (opt ? opt.dataset.valor : '');
    document.getElementById('renovarValor').value = (valorBase !== '' && valorBase !== null) ? parseFloat(valorBase).toFixed(2) : '';
    document.getElementById('renovarForma').value = v.forma || '';
    document.getElementById('renovarPago').checked = true;
    document.getElementById('renovarObs').value = '';
    document.getElementById('renovarSomar').checked = true;
    // Cotas restantes que serão somadas
    renderRestantes(v.restantes);
    // escapa nome do plano para o resumo
    document.getElementById('renovarResumo').innerHTML = `Vínculo atual: <strong></strong> até <strong>${fmtBR(v.validade)}</strong> · Novo período sugerido: <strong>${fmtBR(inicio)}</strong> a <strong>${fmtBR(venc)}</strong> (${duracao} dias).`;
    document.querySelector('#renovarResumo strong').textContent = v.plano_nome || '';
    sel.onchange = function(){
        const o = this.options[this.selectedIndex];
        if(o) document.getElementById('renovarValor').value = parseFloat(o.dataset.valor || 0).toFixed(2);
        atualizarNovoTotal();
    };
    atualizarNovoTotal();
    mostrarModalRenovar();
}
function renderRestantes(rest){
    const el = document.getElementById('renovarRestantes');
    if(!el) return;
    if(!rest || Object.keys(rest).length === 0){ el.innerHTML = '<span class="text-muted">Sem dados de cotas restantes.</span>'; return; }
    let tem = false, html = 'Serão somadas ao novo vínculo:';
    Object.values(rest).forEach(r => {
        if((r.restante ?? 0) > 0){ tem = true; html += `<br>• ${r.nome}: <strong>${r.restante} restante(s)</strong>`; }
    });
    el.innerHTML = tem ? html : 'Nenhuma cota restante — novo vínculo começa zerado.';
}
function abrirPagar(btn){
    const form = document.getElementById('formPagar');
    form.action = btn.dataset.pagarUrl || '';
    document.getElementById('pagarClienteNome').textContent = (btn.dataset.cliente || '') + ' (' + (btn.dataset.plano || '') + ')';
    const total = parseFloat(btn.dataset.total || 0), pago = parseFloat(btn.dataset.pago || 0), falta = parseFloat(btn.dataset.falta || 0);
    const fmt = v => 'R$ ' + Number(v || 0).toFixed(2).replace('.', ',');
    document.getElementById('pagarResumo').innerHTML = `Total contratado: <strong>${fmt(total)}</strong> · já pago: <strong>${fmt(pago)}</strong> · <strong>falta ${fmt(falta)}</strong> — pode pagar tudo ou uma parte; cada pagamento entra no Caixa.`;
    document.getElementById('pagarValor').value = falta ? falta.toFixed(2) : '';
    document.getElementById('pagarValor').max = falta ? falta.toFixed(2) : '';
    const el = document.getElementById('modalPagar');
    if(window.bootstrap && bootstrap.Modal){ (bootstrap.Modal.getOrCreateInstance ? bootstrap.Modal.getOrCreateInstance(el) : new bootstrap.Modal(el)).show(); }
    else if(window.$ && $.fn && $.fn.modal){ $('#modalPagar').modal('show'); }
}
// Delegação: funciona mesmo com Livewire / paginação
document.addEventListener('click', function(e){
    const btnP = e.target.closest ? e.target.closest('.btn-pagar') : null;
    if(btnP){ e.preventDefault(); abrirPagar(btnP); return; }
    const btn = e.target.closest ? e.target.closest('.btn-renovar') : null;
    if(!btn) return;
    e.preventDefault();
    let restantes = {};
    try{ restantes = btn.dataset.restantes ? JSON.parse(btn.dataset.restantes) : {}; }catch(err){ restantes = {}; }
    abrirRenovacao({
        id: btn.dataset.id,
        cliente: btn.dataset.cliente,
        plano_id: btn.dataset.planoId,
        plano_nome: btn.dataset.planoNome,
        validade: btn.dataset.validade,
        inicio: btn.dataset.inicio,
        valor: btn.dataset.valor,
        debito: btn.dataset.debito,
        forma: btn.dataset.forma,
        renewUrl: btn.dataset.renewUrl,
        restantes: restantes
    });
});
</script>
@endpush
@endsection
