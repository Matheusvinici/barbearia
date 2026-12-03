@extends('layouts.app')

@section('title', 'Ficha do Plano')
@section('breadcrumb', 'Clientes Planos / Ficha')

@php
$slug = request()->route('barbearia')?->slug;
$backRoute = $slug ? route('tenant.admin.clientes-planos.index', $slug) : route('admin.clientes-planos.index');
$fichaRoute = function($id) use ($slug) { return $slug ? route('tenant.admin.clientes-planos.ficha', [$slug, $id]) : route('admin.clientes-planos.ficha', $id); };
$realizarRoute = $slug ? route('tenant.admin.clientes-planos.realizar-atendimento', [$slug, $vinculo->id]) : route('admin.clientes-planos.realizar-atendimento', $vinculo->id);
$pagarRoute = $slug ? route('tenant.admin.clientes-planos.pagar', [$slug, $vinculo->id]) : route('admin.clientes-planos.pagar', $vinculo->id);
$planoValor = (float) ($vinculo->valor_total ?? $vinculo->plano->valor ?? 0);
$pagoValor = (float) ($vinculo->valor_pago ?? 0);
$falta = max(0, $planoValor - $pagoValor);
$totalRestante = (int) $vinculo->total_restante;
$totalContratada = (int) $vinculo->total_contratada;
$totalUsada = (int) $vinculo->total_usada;
$validade = $vinculo->vencimento ?? $vinculo->data_fim;
@endphp

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-0">Ficha do Plano</h4>
        <small class="text-muted">{{ $vinculo->cliente->nome }} · {{ $vinculo->plano->nome }} · Vínculo #{{ $vinculo->id }}</small>
        @if($vinculo->renovadoDe)
        <br><small class="text-muted">Renovação do vínculo <a href="{{ $fichaRoute($vinculo->renovadoDe->id) }}">#{{ $vinculo->renovadoDe->id }} ({{ $vinculo->renovadoDe->plano->nome ?? '-' }})</a></small>
        @endif
    </div>
    <a href="{{ $backRoute }}" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
</div>

<div class="row mb-3">
    <div class="col-md-3 mb-2">
        <div class="card h-100">
            <div class="card-body">
                <small class="text-muted d-block">Total contratado</small>
                <strong style="font-size:18px;">R$ {{ number_format($planoValor, 2, ',', '.') }}</strong>
                @if((float)($vinculo->debito_transferido ?? 0) > 0)
                <br><small class="badge bg-warning text-dark">inclui R$ {{ number_format((float)$vinculo->debito_transferido, 2, ',', '.') }} débito anterior</small>
                @endif
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-2">
        <div class="card h-100">
            <div class="card-body">
                <small class="text-muted d-block">Já pago</small>
                <strong style="font-size:18px;color:#198754;">R$ {{ number_format($pagoValor, 2, ',', '.') }}</strong>
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-2">
        <div class="card h-100">
            <div class="card-body">
                <small class="text-muted d-block">Pendente</small>
                <strong style="font-size:18px;color:{{ $falta > 0 ? '#dc3545' : '#198754' }};">R$ {{ number_format($falta, 2, ',', '.') }}</strong>
                @if($vinculo->pago)
                <br><span class="badge bg-success">Pago</span>
                @elseif($pagoValor > 0.009)
                <br><span class="badge bg-warning text-dark">Parcial</span>
                @else
                <br><span class="badge bg-danger">Pendente</span>
                @endif
            </div>
        </div>
    </div>
    <div class="col-md-3 mb-2">
        <div class="card h-100">
            <div class="card-body">
                <small class="text-muted d-block">Cotas (usadas/total)</small>
                <strong style="font-size:18px;">{{ $totalUsada }}/{{ $totalContratada }}</strong>
                <small class="text-muted d-block">{{ $totalRestante }} restante(s) · {{ $validade ? 'Válido até '.$validade->format('d/m/Y') : 'Sem validade' }}</small>
            </div>
        </div>
    </div>
</div>

@if($pagoValor > $totalRegistrado + 0.009)
<div class="alert alert-warning py-2 small">
    O valor pago no plano é R$ {{ number_format($pagoValor, 2, ',', '.') }}, mas o total lançado no caixa é R$ {{ number_format($totalRegistrado, 2, ',', '.') }}. Pagamentos anteriores podem não ter sido registrados.
</div>
@endif

{{-- Dar baixa: receber parcial / quitar --}}
<div class="card mb-3 border-success" id="dar-baixa">
    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-dollar-sign"></i> Dar baixa (pagamento)</h5>
        <small class="text-white-50">cada pagamento entra no Caixa</small>
    </div>
    <div class="card-body">
        @if(session('success'))
        <div class="alert alert-success py-2">{{ session('success') }}</div>
        @endif
        @if($falta > 0.009)
        <div class="row g-2">
            <div class="col-md-7">
                <form action="{{ $pagarRoute }}" method="POST" class="d-flex flex-wrap gap-2 align-items-end">
                    @csrf
                    <div>
                        <label class="form-label small mb-1">Receber valor R$ (parcial ou total)</label>
                        <input type="number" step="0.01" min="0.01" max="{{ number_format($falta, 2, '.', '') }}" name="valor" class="form-control" placeholder="0,00" required value="{{ number_format($falta, 2, '.', '') }}" style="min-width:160px">
                    </div>
                    <div>
                        <label class="form-label small mb-1">Forma</label>
                        <select name="forma_pagamento" class="form-control">
                            <option value="">Selecione...</option>
                            @foreach(['Dinheiro','Pix','Cartão de Crédito','Cartão de Débito','Boleto','Outro'] as $f)
                            <option value="{{ $f }}" {{ $vinculo->forma_pagamento==$f ? 'selected':'' }}>{{ $f }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-success"><i class="fas fa-hand-holding-usd"></i> Receber</button>
                </form>
            </div>
            <div class="col-md-5 d-flex align-items-end justify-content-md-end">
                <form action="{{ $pagarRoute }}" method="POST" class="d-inline" onsubmit="return confirm('Quitar R$ {{ number_format($falta, 2, ',', '.') }}? (entra no Caixa)')">
                    @csrf
                    <input type="hidden" name="valor" value="{{ number_format($falta, 2, '.', '') }}">
                    <input type="hidden" name="forma_pagamento" value="{{ $vinculo->forma_pagamento ?: 'Dinheiro' }}">
                    <button type="submit" class="btn btn-outline-success"><i class="fas fa-check"></i> Quitar R$ {{ number_format($falta, 2, ',', '.') }}</button>
                </form>
            </div>
        </div>
        @elseif(!$vinculo->pago && $pagoValor > 0.009)
        <form action="{{ $pagarRoute }}" method="POST" class="d-inline" onsubmit="return confirm('Confirmar recebimento de R$ {{ number_format($pagoValor, 2, ',', '.') }}? (lança no Caixa)')">
            @csrf
            <input type="hidden" name="confirmar" value="1">
            <div class="alert alert-warning py-2 small mb-2">Valor de R$ {{ number_format($pagoValor, 2, ',', '.') }} registrado mas ainda sem baixa — confirme para lançar no Caixa e marcar como pago.</div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-check-double"></i> Confirmar recebimento R$ {{ number_format($pagoValor, 2, ',', '.') }}</button>
        </form>
        @else
        <div class="alert alert-success py-2 small mb-0">Plano quitado — nada a receber.</div>
        @endif
    </div>
</div>

{{-- Cadeia de renovações --}}
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-sync-alt"></i> Histórico de vínculos do cliente</h5>
        <small class="text-muted">Renovações mantêm o vínculo anterior encerrado</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0" style="font-size:13px">
                <thead><tr><th>#</th><th>Plano</th><th>Período</th><th>Cotas</th><th>Pagamento</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach($anteriores as $a)
                    @php $av = $a->vencimento ?? $a->data_fim; $af = max(0, (float)($a->valor_total ?? $a->plano->valor ?? 0) - (float)$a->valor_pago); @endphp
                    <tr class="table-light">
                        <td>#{{ $a->id }}</td>
                        <td>{{ $a->plano->nome ?? '-' }}<br><small class="text-muted">R$ {{ number_format((float)($a->valor_total ?? $a->plano->valor ?? 0), 2, ',', '.') }}</small></td>
                        <td><small>{{ $a->data_inicio?->format('d/m/Y') }} a {{ $av?->format('d/m/Y') }}</small></td>
                        <td><small>{{ $a->total_usada }}/{{ $a->total_contratada }} usadas</small></td>
                        <td><small>R$ {{ number_format((float)$a->valor_pago, 2, ',', '.') }} pago @if($af>0) · <span class="text-danger">falta R$ {{ number_format($af,2,',','.') }}</span>@else · <span class="text-success">quitado</span>@endif</small></td>
                        <td><span class="badge bg-secondary">Anterior / encerrado</span></td>
                        <td><a href="{{ $fichaRoute($a->id) }}" class="btn btn-sm btn-outline-info">ver</a></td>
                    </tr>
                    @endforeach
                    <tr class="table-primary">
                        <td><strong>#{{ $vinculo->id }}</strong></td>
                        <td><strong>{{ $vinculo->plano->nome }}</strong><br><small class="text-muted">R$ {{ number_format($planoValor, 2, ',', '.') }}</small></td>
                        <td><small>{{ $vinculo->data_inicio?->format('d/m/Y') }} a {{ $validade?->format('d/m/Y') }}</small></td>
                        <td><small>{{ $totalUsada }}/{{ $totalContratada }} usadas · {{ $totalRestante }} restantes</small></td>
                        <td><small>R$ {{ number_format($pagoValor, 2, ',', '.') }} pago @if($falta>0) · <span class="text-danger">falta R$ {{ number_format($falta,2,',','.') }}</span>@else · <span class="text-success">quitado</span>@endif</small></td>
                        <td><span class="badge bg-primary">Atual</span> @if(!$vinculo->ativo)<span class="badge bg-secondary">encerrado</span>@endif</td>
                        <td></td>
                    </tr>
                    @foreach($posteriores as $p)
                    @php $pv = $p->vencimento ?? $p->data_fim; $pf = max(0, (float)($p->valor_total ?? $p->plano->valor ?? 0) - (float)$p->valor_pago); @endphp
                    <tr class="table-success">
                        <td>#{{ $p->id }}</td>
                        <td>{{ $p->plano->nome ?? '-' }}<br><small class="text-muted">R$ {{ number_format((float)($p->valor_total ?? $p->plano->valor ?? 0), 2, ',', '.') }}</small></td>
                        <td><small>{{ $p->data_inicio?->format('d/m/Y') }} a {{ $pv?->format('d/m/Y') }}</small></td>
                        <td><small>{{ $p->total_usada }}/{{ $p->total_contratada }} usadas</small></td>
                        <td><small>R$ {{ number_format((float)$p->valor_pago, 2, ',', '.') }} pago @if($pf>0) · <span class="text-danger">falta R$ {{ number_format($pf,2,',','.') }}</span>@else · <span class="text-success">quitado</span>@endif</small></td>
                        <td><span class="badge bg-success">Renovação</span></td>
                        <td><a href="{{ $fichaRoute($p->id) }}" class="btn btn-sm btn-outline-success">ver</a></td>
                    </tr>
                    @endforeach
                    @if($anteriores->isEmpty() && $posteriores->isEmpty())
                    <tr><td colspan="7" class="text-center text-muted py-3 small">Vínculo único — ainda sem renovações. Ao renovar, o anterior aparece aqui.</td></tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Realizar atendimento: usar cota / abater valor / pagar por fora --}}
<div class="card mb-3 border-primary" id="realizar-atendimento">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-cash-register"></i> Realizar atendimento deste cliente</h5>
        <small class="text-white-50">usa cota, abate valor pago ou cobra por fora</small>
    </div>
    <div class="card-body">
        @if($errors->any())
        <div class="alert alert-danger py-2 mb-2">
            <ul class="mb-0 small">
                @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif
        @if($pendentes->isEmpty())
        <div class="alert alert-light border small mb-0">Nenhum atendimento pendente/confirmado para {{ $vinculo->cliente->nome }}. Os atendimentos aparecem aqui quando o agendamento está pendente ou confirmado — aí você escolhe usar a cota ou pagar por fora.</div>
        @else
        <form method="POST" action="{{ $realizarRoute }}" id="formRealizarAtendimento">
            @csrf
            <div class="row g-2">
                <div class="col-md-6">
                    <label class="form-label fw-semibold small">Atendimento (pendente/confirmado) *</label>
                    <select name="agendamento_id" id="atendimentoAgendamento" class="form-control" required>
                        <option value="">Selecione o atendimento...</option>
                        @foreach($pendentes as $p)
                        @php
                            $pData = $p->data?->format('d/m/Y') ?? '-';
                            $pHora = is_string($p->hora_inicio) ? substr($p->hora_inicio, 0, 5) : $p->hora_inicio?->format('H:i');
                            $pServ = $p->servicos->pluck('nome')->join(', ') ?: '—';
                            $pVinc = (int)$p->cliente_plano_id === (int)$vinculo->id ? ' · deste plano' : ' · sem plano';
                            $pTotal = (float) ($p->total ?? 0);
                            if ($pTotal <= 0) $pTotal = (float) $p->servicos->sum(fn($s) => (float) ($s->pivot->preco_praticado ?? $s->preco ?? 0));
                        @endphp
                        <option value="{{ $p->id }}" data-valor="{{ $pTotal > 0 ? number_format($pTotal, 2, '.', '') : '' }}" {{ (int)($agendamentoSelecionadoId ?? 0) === (int)$p->id ? 'selected' : '' }}>{{ $pData }} {{ $pHora }} · {{ $p->barbeiro->nome ?? '-' }} · {{ $pServ }} ({{ $p->status }}{{ $pVinc }}){{ $pTotal > 0 ? ' · R$ '.number_format($pTotal, 2, ',', '.') : '' }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">Vindo da agenda? O atendimento já vem pré-selecionado via <code>?agendamento_id=</code>.</small>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Valor recebido (R$) <span class="text-muted" style="font-weight:normal">opcional</span></label>
                    <input type="number" name="valor_pago" id="atendimentoValor" class="form-control" step="0.01" min="0" placeholder="0,00" value="{{ old('valor_pago', $valorSessaoSugerido ?? '') }}">
                    <small class="text-muted" id="atendimentoValorHelp">Para <strong>abater do plano</strong> quando usa cota.</small>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Forma do valor <span class="text-muted" style="font-weight:normal">(se pagou / por fora)</span></label>
                    <select name="forma_pagamento" id="atendimentoForma" class="form-control">
                        <option value="">Selecione...</option>
                        <option value="Dinheiro">Dinheiro</option>
                        <option value="Pix">Pix</option>
                        <option value="Cartão de Crédito">Cartão de Crédito</option>
                        <option value="Cartão de Débito">Cartão de Débito</option>
                        <option value="Boleto">Boleto</option>
                        <option value="Outro">Outro</option>
                    </select>
                    <small class="text-muted">Obrigatória só no <strong>pagar por fora</strong>.</small>
                </div>
                <div class="col-12">
                    <div class="border rounded p-2 d-flex flex-wrap gap-3 align-items-center" style="background:#f8f9fa">
                        <div class="form-check">
                            <input type="checkbox" name="usar_cota" value="1" id="atendimentoUsarCota" class="form-check-input" {{ old('usar_cota', '1') ? 'checked' : '' }}>
                            <label for="atendimentoUsarCota" class="form-check-label fw-semibold">Usar cota do plano <small class="text-muted" style="font-weight:normal">(desconta 1 cota por serviço)</small></label>
                        </div>
                        <small class="text-muted" id="atendimentoModoHelp">Marcado = usa cota (dentro da cota não cobra o atendimento; excedente vai ao caixa; valor acima abate o débito do plano). Desmarcado = <strong>pagar por fora</strong> (não usa cota, cobra o total no caixa).</small>
                    </div>
                </div>
                <div class="col-12 mt-2 d-flex gap-2">
                    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Realizar atendimento</button>
                    <small class="text-muted align-self-center">O consumo da cota e o lançamento no caixa acontecem juntos.</small>
                </div>
            </div>
        </form>
        <script>
        (function(){
            const chk = document.getElementById('atendimentoUsarCota');
            const help = document.getElementById('atendimentoModoHelp');
            const valorHelp = document.getElementById('atendimentoValorHelp');
            const forma = document.getElementById('atendimentoForma');
            const selAg = document.getElementById('atendimentoAgendamento');
            const inpValor = document.getElementById('atendimentoValor');
            function sync(){
                const usando = chk && chk.checked;
                if (help) help.innerHTML = usando
                    ? 'Marcado = usa cota (dentro da cota não cobra o atendimento; excedente vai ao caixa; valor acima abate o débito do plano). Desmarcado = <strong>pagar por fora</strong> (não usa cota, cobra o total no caixa).'
                    : '<strong>Pagar por fora:</strong> não desconta cota e cobra o TOTAL do atendimento no caixa. Informe a forma de pagamento. O campo valor é ignorado.';
                if (valorHelp) valorHelp.innerHTML = usando
                    ? 'Para <strong>abater do plano</strong> quando usa cota.'
                    : 'Ignorado no pagar por fora (o total do atendimento é cobrado).';
                if (forma) forma.required = !usando;
            }
            function preencherValorDoAtendimento(){
                if (!selAg || !inpValor) return;
                const opt = selAg.options[selAg.selectedIndex];
                const v = opt ? (opt.getAttribute('data-valor') || '') : '';
                inpValor.value = v;
            }
            if (chk) { chk.addEventListener('change', sync); sync(); }
            if (selAg) { selAg.addEventListener('change', preencherValorDoAtendimento); }
            @if((int)($agendamentoSelecionadoId ?? 0) > 0)
            setTimeout(function(){ document.getElementById('realizar-atendimento')?.scrollIntoView({behavior:'smooth', block:'start'}); }, 300);
            @endif
        })();
        </script>
        @endif
    </div>
</div>

{{-- Atendimentos vinculados a este plano --}}
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-calendar-check"></i> Atendimentos deste plano ({{ $atendimentos->count() }})</h5>
        <small class="text-muted">{{ $totalUsada }} cota(s) consumida(s) · {{ $totalRestante }} restante(s)</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0" style="font-size:13px">
                <thead><tr><th>Data</th><th>Hora</th><th>Profissional</th><th>Serviços</th><th>Status</th><th>Cota</th></tr></thead>
                <tbody>
                    @forelse($atendimentos as $ag)
                    <tr>
                        <td>{{ $ag->data?->format('d/m/Y') }}</td>
                        <td>{{ is_string($ag->hora_inicio) ? substr($ag->hora_inicio,0,5) : $ag->hora_inicio?->format('H:i') }}</td>
                        <td>{{ $ag->barbeiro->nome ?? '-' }}</td>
                        <td>{{ $ag->servicos->pluck('nome')->join(', ') }}</td>
                        <td>
                            @if($ag->status=='realizado')<span class="badge bg-success">realizado</span>
                            @elseif($ag->status=='confirmado')<span class="badge bg-primary">confirmado</span>
                            @elseif($ag->status=='cancelado')<span class="badge bg-danger">cancelado</span>
                            @elseif($ag->status=='ausente')<span class="badge bg-warning text-dark">ausente</span>
                            @else<span class="badge bg-secondary">pendente</span>@endif
                        </td>
                        <td>
                            @if($ag->planoUso)<span class="badge bg-success">consumiu cota</span>
                            @elseif(in_array($ag->status,['realizado']))<span class="badge bg-light text-dark border">sem consumo</span>
                            @else<span class="badge bg-light text-dark border">agendado</span>@endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Nenhum atendimento vinculado a este plano ainda.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($vinculo->observacoes)
<div class="alert alert-light border small">Obs: {{ $vinculo->observacoes }}</div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Pagamentos registrados</h5>
        <small class="text-muted">{{ $pagamentos->count() }} lançamento(s) · total R$ {{ number_format($totalRegistrado, 2, ',', '.') }}</small>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0" style="font-size:13px">
                <thead>
                    <tr>
                        <th>Data/Hora</th>
                        <th>Descrição</th>
                        <th>Caixa</th>
                        <th>Usuário</th>
                        <th class="text-end">Valor</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pagamentos as $p)
                    <tr>
                        <td>{{ $p->created_at ? $p->created_at->format('d/m/Y H:i') : '-' }}</td>
                        <td>{{ $p->descricao }}</td>
                        <td>{{ $p->caixa && $p->caixa->data ? $p->caixa->data->format('d/m/Y') : '-' }}</td>
                        <td>{{ $p->user->name ?? '-' }}</td>
                        <td class="text-end fw-bold text-success">+ R$ {{ number_format((float) $p->valor, 2, ',', '.') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">Nenhum pagamento registrado no caixa para este plano.</td></tr>
                    @endforelse
                </tbody>
                @if($pagamentos->isNotEmpty())
                <tfoot>
                    <tr>
                        <th colspan="4" class="text-end">Total registrado</th>
                        <th class="text-end">R$ {{ number_format($totalRegistrado, 2, ',', '.') }}</th>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>

<style>
@media (max-width: 768px) {
    #dar-baixa form .btn, #realizar-atendimento .btn { width: 100%; }
}
</style>
@endsection
