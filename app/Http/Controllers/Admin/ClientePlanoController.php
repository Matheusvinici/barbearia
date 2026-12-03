<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TenantScoped;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Caixa;
use App\Models\CaixaMovimentacao;
use App\Models\Cliente;
use App\Models\ClientePlano;
use App\Models\ClientePlanoUso;
use App\Models\Plano;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class ClientePlanoController extends Controller
{
    use TenantScoped;

    public function index()
    {
        // Index mostra SÓ o vínculo atual (ativo) de cada cliente.
        // Histórico completo fica no botão "Histórico" por cliente.
        $query = ClientePlano::with(['cliente', 'plano.quotas.servico', 'usos', 'usos.agendamento', 'caixaMovimentacoes.caixa'])
            ->where('ativo', true);
        if ($this->isTenantContext()) {
            $query->whereIn('barbearia_id', $this->tenantIds());
        }
        $vinculos = $query->latest()->paginate(15);
        $planos = Plano::where('ativo', true)->get();
        $clientes = Cliente::orderBy('nome')->get();
        // Para seleção filtrada por tenant
        if ($this->isTenantContext()) {
            $clientes = Cliente::whereIn('barbearia_id', $this->tenantIds())->orderBy('nome')->get();
        }
        return view('admin.clientes-planos.index', compact('vinculos', 'planos', 'clientes'));
    }

    /**
     * Histórico do cliente: atual + anteriores, com cotas, agendamentos e caixa.
     */
    public function historico(Request $request, ?Barbearia $barbearia = null, ?Cliente $cliente = null)
    {
        abort_if(!$cliente, 404);
        $q = ClientePlano::with([
            'plano.quotas.servico',
            'usos.servico',
            'usos.agendamento.barbeiro',
            'usos.agendamento.servicos',
            'caixaMovimentacoes.caixa',
            'renovadoDe.plano',
        ])->where('cliente_id', $cliente->id);
        if ($this->isTenantContext()) {
            $q->whereIn('barbearia_id', $this->tenantIds());
        }
        $historico = $q->orderByDesc('data_inicio')->orderByDesc('id')->get()->map(function ($cp) use ($cliente) {
            $validade = $cp->vencimento ?? $cp->data_fim;
            // Agendamentos realizados no período do vínculo que NÃO usaram o plano
            // (explica o "Nenhum agendamento usado" quando o serviço foi pago à parte)
            $usadosIds = $cp->usos->pluck('agendamento_id')->filter()->all();
            $qAg = \App\Models\Agendamento::with(['servicos', 'barbeiro'])
                ->where('cliente_id', $cliente->id)
                ->where('status', 'realizado')
                ->whereNotIn('id', array_merge($usadosIds, [0]));
            if ($cp->data_inicio) $qAg->whereDate('data', '>=', $cp->data_inicio->format('Y-m-d'));
            if ($validade) $qAg->whereDate('data', '<=', $validade->format('Y-m-d'));
            $avulsos = $qAg->orderByDesc('data')->get()->map(fn($a) => [
                'id' => $a->id,
                'data' => $a->data?->format('d/m/Y'),
                'hora' => $a->hora_inicio?->format('H:i'),
                'barbeiro' => $a->barbeiro->nome ?? '-',
                'servicos' => $a->servicos->pluck('nome')->implode(', '),
                'forma_pagamento' => $a->forma_pagamento,
                'usar_plano' => (bool) $a->usar_plano,
            ])->values();
            return [
                'id' => $cp->id,
                'plano_nome' => $cp->plano->nome ?? '-',
                'plano_valor' => (float) ($cp->plano->valor ?? 0),
                'data_inicio' => $cp->data_inicio?->format('Y-m-d'),
                'data_inicio_br' => $cp->data_inicio?->format('d/m/Y'),
                'data_fim' => $validade?->format('Y-m-d'),
                'data_fim_br' => $validade?->format('d/m/Y'),
                'ativo' => (bool) $cp->ativo,
                'expirado' => $cp->expirado,
                'pago' => (bool) $cp->pago,
                'pago_em' => $cp->pago_em?->format('d/m/Y H:i'),
                'valor_pago' => (float) ($cp->valor_pago ?? 0),
                'forma_pagamento' => $cp->forma_pagamento,
                'observacoes' => $cp->observacoes,
                'renovado_de_id' => $cp->renovado_de_id,
                'bonus_quotas' => $cp->getBonusQuotasArray(),
                'total_contratada' => $cp->total_contratada,
                'total_usada' => $cp->total_usada,
                'total_restante' => $cp->total_restante,
                'quotas' => $cp->saldo->map(fn($s) => [
                    'servico_id' => $s['servico_id'],
                    'servico_nome' => $cp->plano->quotas->where('servico_id', $s['servico_id'])->first()?->servico->nome ?? ('Serv#' . $s['servico_id']),
                    'base' => $s['base'] ?? $s['contratada'],
                    'bonus' => $s['bonus'] ?? 0,
                    'contratada' => $s['contratada'],
                    'usada' => $s['usada'],
                    'restante' => $s['restante'],
                ])->values(),
                'usos' => $cp->usos->map(fn($u) => [
                    'id' => $u->id,
                    'servico' => $u->servico->nome ?? ('Serv#' . $u->servico_id),
                    'usado_em' => $u->usado_em?->format('d/m/Y H:i'),
                    'agendamento_id' => $u->agendamento_id,
                    'agendamento_data' => $u->agendamento?->data?->format('d/m/Y'),
                    'agendamento_hora' => $u->agendamento?->hora_inicio?->format('H:i'),
                    'barbeiro' => $u->agendamento?->barbeiro->nome ?? '-',
                ])->values(),
                'avulsos' => $avulsos,
                'caixa' => $cp->caixaMovimentacoes->map(fn($m) => [
                    'id' => $m->id,
                    'caixa_id' => $m->caixa_id,
                    'caixa_data' => $m->caixa?->data?->format('d/m/Y') ?? '-',
                    'valor' => (float) $m->valor,
                    'tipo' => $m->tipo,
                    'descricao' => $m->descricao,
                ])->values(),
            ];
        })->values();

        return response()->json([
            'cliente_id' => $cliente->id,
            'cliente_nome' => $cliente->nome,
            'historico' => $historico,
        ]);
    }

    /**
     * Ficha do vínculo: resumo, cadeia de renovações, dar baixa (pagar),
     * realizar atendimento (usar cota / abater / pagar por fora),
     * atendimentos e pagamentos registrados.
     */
    public function ficha(Request $request, ?Barbearia $barbearia = null, ?ClientePlano $clientesPlano = null)
    {
        abort_if(!$clientesPlano, 404);
        $vinculo = $clientesPlano->load([
            'cliente', 'plano.quotas.servico', 'usos.servico', 'usos.agendamento.barbeiro',
            'renovadoDe.plano', 'renovacoes.plano',
        ]);

        if ($this->isTenantContext() && !in_array($vinculo->barbearia_id, $this->tenantIds())) {
            abort(403);
        }

        $pagamentos = CaixaMovimentacao::with(['caixa', 'user'])
            ->where('origem_type', ClientePlano::class)
            ->where('origem_id', $vinculo->id)
            ->orderByDesc('created_at')
            ->get();
        $totalRegistrado = (float) $pagamentos->sum('valor');

        // Cadeia de renovações: anteriores (mais antigo -> atual) + posteriores
        $anteriores = collect();
        $cursor = $vinculo->renovadoDe;
        $guard = 0;
        while ($cursor && $guard < 20) {
            $cursor->loadMissing(['plano.quotas.servico', 'usos']);
            $anteriores->prepend($cursor);
            $cursor = ClientePlano::with(['plano.quotas.servico', 'usos'])->find($cursor->renovado_de_id);
            $guard++;
        }
        $posteriores = ClientePlano::with(['plano.quotas.servico', 'usos'])
            ->where('renovado_de_id', $vinculo->id)
            ->orderBy('id')
            ->get();

        // Atendimentos vinculados a este plano
        $atendimentos = \App\Models\Agendamento::with(['servicos', 'barbeiro', 'planoUso'])
            ->where('cliente_plano_id', $vinculo->id)
            ->orderBy('data')
            ->orderBy('hora_inicio')
            ->get();

        // Pendentes do cliente para lançar a partir da ficha: já vinculados + sem plano
        $pendentes = \App\Models\Agendamento::with(['servicos', 'barbeiro', 'clientePlano'])
            ->where('cliente_id', $vinculo->cliente_id)
            ->whereIn('status', ['pendente', 'confirmado'])
            ->where(function ($q) use ($vinculo) {
                $q->where('cliente_plano_id', $vinculo->id)->orWhereNull('cliente_plano_id');
            })
            ->orderBy('data')
            ->orderBy('hora_inicio')
            ->get();
        $agendamentoSelecionadoId = (int) ($request->get('agendamento_id') ?? 0);

        $valorSessaoSugerido = '';
        if ($agendamentoSelecionadoId > 0) {
            $sel = $pendentes->firstWhere('id', $agendamentoSelecionadoId);
            if ($sel) {
                $totalSel = (float) ($sel->total ?? 0);
                if ($totalSel <= 0) {
                    $totalSel = (float) $sel->servicos->sum(fn ($s) => (float) ($s->pivot->preco_praticado ?? $s->preco ?? 0));
                }
                if ($totalSel > 0) {
                    $valorSessaoSugerido = number_format($totalSel, 2, '.', '');
                }
            }
        }

        return view('admin.clientes-planos.ficha', compact(
            'vinculo', 'pagamentos', 'totalRegistrado', 'anteriores', 'posteriores',
            'atendimentos', 'pendentes', 'agendamentoSelecionadoId', 'valorSessaoSugerido'
        ));
    }

    /**
     * Realiza um atendimento a partir da ficha do plano.
     *  - usar cota (dentro da cota = sem cobrança)
     *  - usar cota + valor recebido (abate o débito do plano e entra no Caixa)
     *  - pagar por fora (não usa cota, cobra o total no Caixa)
     */
    public function realizarAtendimento(Request $request, ?Barbearia $barbearia = null, ?ClientePlano $clientesPlano = null)
    {
        abort_if(!$clientesPlano, 404);
        $vinculo = $clientesPlano->load(['cliente', 'plano.quotas', 'usos']);

        if ($this->isTenantContext() && !in_array($vinculo->barbearia_id, $this->tenantIds())) {
            abort(403);
        }

        $data = $request->validate([
            'agendamento_id' => 'required|exists:agendamentos,id',
            'usar_cota' => 'nullable|boolean',
            'valor_pago' => 'nullable|numeric|min:0',
            'forma_pagamento' => 'nullable|string|max:50',
        ]);

        $ag = \App\Models\Agendamento::with(['servicos', 'cliente'])->findOrFail($data['agendamento_id']);

        if ((int) $ag->cliente_id !== (int) $vinculo->cliente_id) {
            return back()->withErrors(['agendamento_id' => 'Este agendamento é de outro cliente.'])->withInput();
        }
        if (!in_array($ag->status, ['pendente', 'confirmado'])) {
            return back()->withErrors(['agendamento_id' => 'Agendamento não pode ser realizado (status: ' . $ag->status . ').'])->withInput();
        }

        $usarCota = $request->boolean('usar_cota', true);
        $valorPago = max(0, (float) ($data['valor_pago'] ?? 0));
        $forma = trim((string) ($data['forma_pagamento'] ?? ''));

        $routeArgs = $this->isTenantContext() ? [$this->getTenant()->slug, $vinculo->id] : [$vinculo->id];
        $fichaRoute = $this->isTenantContext()
            ? route('tenant.admin.clientes-planos.ficha', $routeArgs)
            : route('admin.clientes-planos.ficha', $routeArgs);

        if ($usarCota) {
            $ag->update([
                'cliente_plano_id' => $vinculo->id,
                'usar_plano' => true,
                'status' => 'realizado',
                'forma_pagamento' => $valorPago > 0 ? ($forma !== '' ? $forma . ' + Plano' : 'Plano (com pagamento)') : 'Plano',
            ]);

            // Consome 1 cota por serviço dentro da cota (evita duplicidade)
            $vinculo->loadMissing(['plano.quotas', 'usos']);
            $ag->load(['servicos']);
            foreach ($ag->servicos as $servico) {
                if (!$vinculo->isServicoDentroDaCota($servico->id)) continue;
                if (ClientePlanoUso::where('agendamento_id', $ag->id)->where('servico_id', $servico->id)->exists()) continue;
                ClientePlanoUso::create([
                    'cliente_plano_id' => $vinculo->id,
                    'agendamento_id' => $ag->id,
                    'servico_id' => $servico->id,
                    'usado_em' => now(),
                ]);
                $vinculo->load('usos');
            }

            $msgPartes = ['Atendimento realizado usando a cota do plano #' . $vinculo->id . '.'];

            // Excedente (serviço fora da cota) cobra no Caixa automaticamente
            $agFresh = $ag->fresh()->load(['servicos', 'cliente', 'clientePlano.plano', 'clientePlano.usos']);
            $resumo = $agFresh->resumo_plano;
            if (($resumo['tem_plano'] ?? false) && !($resumo['expirado'] ?? true) && ($resumo['pago'] ?? false)) {
                $excedente = (float) ($resumo['valor_excedente'] ?? 0);
                if ($excedente > 0.009) {
                    $this->registrarAtendimentoNoCaixa($agFresh, $excedente, "Serviço realizado (excedente plano #{$vinculo->id}) - {$agFresh->cliente->nome}");
                    $msgPartes[] = 'Excedente de R$ ' . number_format($excedente, 2, ',', '.') . ' lançado no caixa.';
                } else {
                    $msgPartes[] = 'Dentro da cota — sem cobrança do atendimento.';
                }
            } else {
                $this->registrarAtendimentoNoCaixa($agFresh, (float) $agFresh->total, "Serviço realizado (plano #{$vinculo->id} inválido) - {$agFresh->cliente->nome}");
                $msgPartes[] = 'Atenção: plano vencido ou não pago — total cobrado no caixa.';
            }

            // Valor recebido abate o débito do plano e entra no Caixa
            if ($valorPago > 0) {
                $vinculo = $vinculo->fresh()->load(['cliente', 'plano']);
                $totalContratado = (float) ($vinculo->valor_total ?? $vinculo->plano?->valor ?? 0);
                $pendente = max(0, $totalContratado - (float) $vinculo->valor_pago);
                $abate = min($valorPago, $pendente > 0.009 ? $pendente : $valorPago);
                if ($abate > 0) {
                    $vinculo->valor_pago = round((float) $vinculo->valor_pago + $abate, 2);
                    if ($forma !== '') {
                        $vinculo->forma_pagamento = $forma;
                    }
                    if ($totalContratado > 0 && (float) $vinculo->valor_pago >= $totalContratado - 0.009) {
                        $vinculo->pago = true;
                        $vinculo->pago_em = $vinculo->pago_em ?? now();
                    }
                    $vinculo->save();
                    $this->registrarPagamentoNoCaixa($vinculo, $abate, "Plano {$vinculo->plano->nome} - {$vinculo->cliente->nome} (recebido na sessão " . now()->format('d/m/Y') . ($forma !== '' ? " - {$forma}" : '') . ')', now()->format('Y-m-d'));
                    $msgPartes[] = 'Pagamento de R$ ' . number_format($abate, 2, ',', '.') . ' abatido do plano.';
                }
            }

            return redirect()->to($fichaRoute)->with('success', implode(' ', $msgPartes));
        }

        // Pagar por fora: não usa cota, cobra total no caixa
        if ($forma === '') {
            return back()->withErrors(['forma_pagamento' => 'Informe a forma de pagamento para pagar por fora.'])->withInput();
        }
        $ag->update([
            'status' => 'realizado',
            'usar_plano' => false,
            'cliente_plano_id' => ((int) $ag->cliente_plano_id === (int) $vinculo->id) ? null : $ag->cliente_plano_id,
            'forma_pagamento' => $forma,
        ]);
        ClientePlanoUso::where('agendamento_id', $ag->id)->where('cliente_plano_id', $vinculo->id)->delete();

        $agFresh = $ag->fresh()->load(['servicos', 'cliente']);
        $this->registrarAtendimentoNoCaixa($agFresh, (float) $agFresh->total, "Serviço realizado (por fora, sem cota plano #{$vinculo->id}) - {$agFresh->cliente->nome}");

        return redirect()->to($fichaRoute)->with('success', 'Atendimento realizado pagando por fora (sem usar cota). Total de R$ ' . number_format((float) $agFresh->total, 2, ',', '.') . " lançado no caixa ({$forma}).");
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'cliente_id' => 'required|exists:clientes,id',
            'plano_id' => 'required|exists:planos,id',
            'data_inicio' => 'required|date',
            'data_fim' => 'nullable|date|after_or_equal:data_inicio',
            'vencimento' => 'nullable|date|after_or_equal:data_inicio',
            'cpf' => 'nullable|string|max:14',
            'valor_total' => 'nullable|numeric|min:0',
            'valor_pago' => 'nullable|numeric|min:0',
            'forma_pagamento' => 'nullable|string|max:50',
            'pago' => 'boolean',
            'observacoes' => 'nullable|string',
        ]);

        $data['ativo'] = true;
        $barbeariaId = $this->isTenantContext() ? $this->tenantId() : (Cliente::find($data['cliente_id'])?->barbearia_id);
        // Fallback para admin global: usa barbearia do usuário ou primeira cadastrada para não ficar null e sumir do caixa tenant
        if (!$barbeariaId) {
            $user = Auth::guard('web')->user();
            $barbeariaId = $user?->ownedBarbearias()->first()?->id ?? \App\Models\Barbearia::first()?->id;
        }
        $data['barbearia_id'] = $barbeariaId;
        $data['pago'] = $request->boolean('pago', false);
        $planoRef = Plano::find($data['plano_id']);
        if (empty($data['valor_total'])) {
            $data['valor_total'] = $data['valor_pago'] ?? $planoRef?->valor ?? 0;
        }
        // Sem marcar pago, não há recebimento: ignora valor pré-preenchido que cobriria o total
        // (parcial digitada é mantida; a baixa é feita em Pagar/Receber com entrada no Caixa)
        if (!$data['pago'] && (float) ($data['valor_total'] ?? 0) > 0 && (float) ($data['valor_pago'] ?? 0) >= (float) $data['valor_total'] - 0.009) {
            $data['valor_pago'] = 0;
        }
        if ($data['pago']) {
            $data['pago_em'] = now();
            if (empty($data['valor_pago'])) {
                $data['valor_pago'] = $data['valor_total'] ?? $planoRef?->valor ?? 0;
            }
            if ((float) ($data['valor_total'] ?? 0) > 0 && (float) ($data['valor_pago'] ?? 0) > (float) $data['valor_total'] + 0.009) {
                return back()->withErrors(['valor_pago' => 'O valor pago (R$ ' . number_format((float) $data['valor_pago'], 2, ',', '.') . ') é maior que o total contratado (R$ ' . number_format((float) $data['valor_total'], 2, ',', '.') . '). Não é permitido pagar a mais.'])->withInput();
            }
        }
        if (!empty($data['vencimento']) && empty($data['data_fim'])) {
            $data['data_fim'] = $data['vencimento'];
        } elseif (!empty($data['data_fim']) && empty($data['vencimento'])) {
            $data['vencimento'] = $data['data_fim'];
        }

        $vinculo = ClientePlano::create($data);

        if ($vinculo->pago && $vinculo->valor_pago > 0) {
            $this->registrarPagamentoNoCaixa($vinculo);
        }

        $route = $this->isTenantContext()
            ? route('tenant.admin.clientes-planos.index', $this->getTenant()->slug)
            : route('admin.clientes-planos.index');

        return redirect()->to($route)->with('success', 'Cliente vinculado ao plano com sucesso!');
    }

    public function edit(?Barbearia $barbearia = null, ?ClientePlano $clientesPlano = null)
    {
        abort_if(!$clientesPlano, 404);
        $vinculo = $clientesPlano->load(['cliente', 'plano.quotas.servico', 'usos']);
        $planos = Plano::where('ativo', true)->get();
        return view('admin.clientes-planos.edit', compact('vinculo', 'planos'));
    }

    public function update(Request $request, ?Barbearia $barbearia = null, ?ClientePlano $clientesPlano = null)
    {
        abort_if(!$clientesPlano, 404);
        $valorPagoAnterior = (float) $clientesPlano->valor_pago;

        $data = $request->validate([
            'plano_id' => 'required|exists:planos,id',
            'data_inicio' => 'required|date',
            'data_fim' => 'nullable|date|after_or_equal:data_inicio',
            'vencimento' => 'nullable|date|after_or_equal:data_inicio',
            'cpf' => 'nullable|string|max:14',
            'valor_total' => 'nullable|numeric|min:0',
            'valor_pago' => 'nullable|numeric|min:0',
            'forma_pagamento' => 'nullable|string|max:50',
            'pago' => 'boolean',
            'ativo' => 'boolean',
            'observacoes' => 'nullable|string',
        ]);

        $data['ativo'] = $request->boolean('ativo', true);
        $data['pago'] = $request->boolean('pago', false);
        if ($data['pago']) {
            $data['pago_em'] = $clientesPlano->pago_em ?? now();
            if (empty($data['valor_pago'])) {
                $plano = Plano::find($data['plano_id']);
                $data['valor_pago'] = $clientesPlano->valor_pago ?? $plano?->valor ?? 0;
            }
        } else {
            $data['pago_em'] = null;
        }
        $totalRefUpd = (float) ($data['valor_total'] ?? $clientesPlano->valor_total ?? Plano::find($data['plano_id'])?->valor ?? 0);
        if ($totalRefUpd > 0 && (float) ($data['valor_pago'] ?? 0) > $totalRefUpd + 0.009) {
            return back()->withErrors(['valor_pago' => 'O valor pago (R$ ' . number_format((float) $data['valor_pago'], 2, ',', '.') . ') é maior que o total contratado (R$ ' . number_format($totalRefUpd, 2, ',', '.') . '). Não é permitido pagar a mais.'])->withInput();
        }
        if (!empty($data['vencimento']) && empty($data['data_fim'])) {
            $data['data_fim'] = $data['vencimento'];
        } elseif (!empty($data['data_fim']) && empty($data['vencimento'])) {
            $data['vencimento'] = $data['data_fim'];
        }

        $clientesPlano->update($data);

        // Lança no Caixa só a diferença paga a mais (evita duplicar o que já entrou)
        $diferencaPaga = (float) $clientesPlano->valor_pago - $valorPagoAnterior;
        if ($diferencaPaga > 0.009) {
            $this->registrarPagamentoNoCaixa($clientesPlano, $diferencaPaga);
        }

        $route = $this->isTenantContext()
            ? route('tenant.admin.clientes-planos.index', $this->getTenant()->slug)
            : route('admin.clientes-planos.index');

        return redirect()->to($route)->with('success', 'Vínculo atualizado com sucesso!');
    }

    /**
     * Renova o plano de um cliente: encerra o vínculo atual (ativo=false)
     * e cria um novo vínculo para o mesmo cliente.
     * Se somar_cotas=true, as cotas restantes do vínculo anterior são
     * somadas como bônus no novo vínculo.
     * Pagamento (quando pago) entra no Caixa automaticamente.
     */
    public function renew(Request $request, ?Barbearia $barbearia = null, ?ClientePlano $clientesPlano = null)
    {
        abort_if(!$clientesPlano, 404);
        $clientesPlano->load(['cliente', 'plano.quotas', 'usos']);

        $data = $request->validate([
            'plano_id' => 'nullable|exists:planos,id',
            'data_inicio' => 'nullable|date',
            'data_fim' => 'nullable|date|after_or_equal:data_inicio',
            'vencimento' => 'nullable|date|after_or_equal:data_inicio',
            'valor_pago' => 'nullable|numeric|min:0',
            'forma_pagamento' => 'nullable|string|max:50',
            'pago' => 'boolean',
            'somar_cotas' => 'boolean',
            'transferir_debito' => 'boolean',
            'observacoes' => 'nullable|string',
        ]);

        $planoId = $data['plano_id'] ?? $clientesPlano->plano_id;
        $plano = Plano::find($planoId);

        // Débito do vínculo anterior que pode ser transferido para a renovação (igual fisio)
        $totalAnterior = (float) ($clientesPlano->valor_total ?? $clientesPlano->plano?->valor ?? 0);
        $debitoAnterior = max(0, $totalAnterior - (float) ($clientesPlano->valor_pago ?? 0));
        $transferirDeb = $request->boolean('transferir_debito', true) && $debitoAnterior > 0.009;
        $debitoTransf = $transferirDeb ? round($debitoAnterior, 2) : 0;
        $precoNovo = max(0, (float) ($plano?->valor ?? 0) + $debitoTransf);

        // Data início: informada > dia seguinte ao vencimento anterior (se futuro) > hoje
        $validadeAnterior = $clientesPlano->vencimento ?? $clientesPlano->data_fim;
        $inicioSugerido = Carbon::now()->startOfDay();
        if ($validadeAnterior && Carbon::parse($validadeAnterior)->startOfDay()->gte($inicioSugerido)) {
            $inicioSugerido = Carbon::parse($validadeAnterior)->startOfDay()->addDay();
        }
        $dataInicio = !empty($data['data_inicio'])
            ? Carbon::parse($data['data_inicio'])->startOfDay()
            : $inicioSugerido;

        // Duração anterior para sugerir o novo vencimento (fallback 30 dias)
        $duracaoDias = 30;
        if ($clientesPlano->data_inicio && $validadeAnterior) {
            $duracaoDias = max(1, Carbon::parse($clientesPlano->data_inicio)->startOfDay()
                ->diffInDays(Carbon::parse($validadeAnterior)->startOfDay()));
        }
        $vencimento = !empty($data['vencimento'])
            ? Carbon::parse($data['vencimento'])->startOfDay()
            : (!empty($data['data_fim'])
                ? Carbon::parse($data['data_fim'])->startOfDay()
                : $dataInicio->copy()->addDays($duracaoDias));

        $pago = $request->boolean('pago', false);
        $valorPago = $data['valor_pago'] ?? null;
        if ($pago && ($valorPago === null || $valorPago === '')) {
            $valorPago = $precoNovo > 0 ? $precoNovo : ($plano?->valor ?? $clientesPlano->valor_pago ?? 0);
        }
        if ($pago && $precoNovo > 0 && (float) ($valorPago ?? 0) > $precoNovo + 0.009) {
            return back()->withErrors(['valor_pago' => 'O valor pago (R$ ' . number_format((float) $valorPago, 2, ',', '.') . ') é maior que o novo total (R$ ' . number_format($precoNovo, 2, ',', '.') . '). Não é permitido pagar a mais.'])->withInput();
        }
        // Sem marcar pago, ignora valor pré-preenchido que cobriria o total (não houve recebimento)
        if (!$pago && $precoNovo > 0 && (float) ($valorPago ?? 0) >= $precoNovo - 0.009) {
            $valorPago = 0;
        }

        // Soma de cotas restantes: carrega saldo do vínculo atual por serviço
        $somarCotas = $request->boolean('somar_cotas', true);
        $bonus = [];
        if ($somarCotas) {
            foreach ($clientesPlano->saldo as $s) {
                if (($s['restante'] ?? 0) > 0) {
                    $bonus[(string) $s['servico_id']] = (int) $s['restante'];
                }
            }
        }

        // Encerra o vínculo anterior (mantém histórico + usos + agendamentos)
        $clientesPlano->update(['ativo' => false]);

        $obsAuto = trim((string) ($data['observacoes'] ?? ''));
        if ($debitoTransf > 0) {
            $notaDeb = "Renovação do vínculo #{$clientesPlano->id}: +R$ " . number_format($debitoTransf, 2, ',', '.') . ' de débito anterior.';
            $obsAuto = trim($obsAuto . ' [' . $notaDeb . ']');
        }

        $novo = ClientePlano::create([
            'barbearia_id' => $clientesPlano->barbearia_id,
            'cliente_id' => $clientesPlano->cliente_id,
            'plano_id' => $planoId,
            'data_inicio' => $dataInicio->format('Y-m-d'),
            'data_fim' => $vencimento->format('Y-m-d'),
            'vencimento' => $vencimento->format('Y-m-d'),
            'valor_total' => $precoNovo,
            'valor_pago' => $valorPago,
            'forma_pagamento' => $data['forma_pagamento'] ?? $clientesPlano->forma_pagamento,
            'pago' => $pago,
            'pago_em' => $pago ? now() : null,
            'ativo' => true,
            'cpf' => $clientesPlano->cpf,
            'observacoes' => $obsAuto ?: null,
            'bonus_quotas' => !empty($bonus) ? $bonus : null,
            'debito_transferido' => $debitoTransf > 0 ? $debitoTransf : 0,
            'renovado_de_id' => $clientesPlano->id,
        ]);

        // Quando pago: vincula ao financeiro (Caixa) automaticamente
        if ($novo->pago && $novo->valor_pago > 0) {
            $this->registrarPagamentoNoCaixa($novo);
        }

        $route = $this->isTenantContext()
            ? route('tenant.admin.clientes-planos.index', $this->getTenant()->slug)
            : route('admin.clientes-planos.index');

        $msgBonus = !empty($bonus)
            ? ' Cotas restantes somadas: ' . collect($bonus)->map(fn($q, $sid) => "{$q}x serv#{$sid}")->implode(', ') . '.'
            : '';
        $msgDebito = $debitoTransf > 0
            ? ' Débito anterior de R$ ' . number_format($debitoTransf, 2, ',', '.') . " transferido — novo total R$ " . number_format($precoNovo, 2, ',', '.') . '.'
            : '';

        return redirect()->to($route)->with('success', "Plano renovado para {$novo->cliente->nome}! Novo período: {$dataInicio->format('d/m/Y')} a {$vencimento->format('d/m/Y')}.{$msgBonus}{$msgDebito}");
    }

    public function destroy(?Barbearia $barbearia = null, ?ClientePlano $clientesPlano = null)
    {
        abort_if(!$clientesPlano, 404);
        $clientesPlano->delete();
        return response()->json(['success' => true, 'message' => 'Vínculo excluído com sucesso']);
    }

    public function dashboard()
    {
        $query = ClientePlano::with([
            'cliente',
            'plano.quotas.servico',
            'usos.servico',
        ])->where('ativo', true);
        if ($this->isTenantContext()) {
            $query->whereIn('barbearia_id', $this->tenantIds());
        }
        $vinculos = $query->get();

        $dados = $vinculos->map(function ($cp) {
            $quotas = $cp->saldo->map(function ($s) use ($cp) {
                $nome = $cp->plano->quotas->where('servico_id', $s['servico_id'])->first()?->servico->nome ?? ('Serv#'.$s['servico_id']);
                $dentro = $s['restante'] > 0;
                return [
                    'servico' => $nome . (($s['bonus'] ?? 0) > 0 ? " (base {$s['base']}+bônus {$s['bonus']})" : ''),
                    'contratada' => $s['contratada'],
                    'utilizada' => $s['usada'],
                    'restante' => $s['restante'],
                    'dentro_da_cota' => $dentro,
                ];
            });

            $totalUsos = $cp->total_usada;
            $totalQuotas = $cp->total_contratada;
            $todasDentro = $quotas->every('dentro_da_cota');

            return [
                'id' => $cp->id,
                'cliente' => $cp->cliente,
                'plano' => $cp->plano,
                'data_inicio' => $cp->data_inicio,
                'data_fim' => $cp->data_fim,
                'vencimento' => $cp->vencimento ?? $cp->data_fim,
                'dias_para_vencer' => $cp->dias_para_vencer,
                'expirado' => $cp->expirado,
                'pago' => $cp->pago,
                'valor_pago' => $cp->valor_pago,
                'forma_pagamento' => $cp->forma_pagamento,
                'cpf' => $cp->cpf,
                'quotas' => $quotas,
                'total_utilizada' => $totalUsos,
                'total_contratada' => $totalQuotas,
                'todas_dentro' => $todasDentro,
            ];
        });

        return view('admin.clientes-planos.dashboard', compact('dados'));
    }

    public function clientePlanoInfo(Request $request, ?Barbearia $barbearia = null, ?Cliente $cliente = null)
    {
        abort_if(!$cliente, 404);
        $cliente->load(['planos.plano.quotas.servico', 'planos.usos']);
        $ativos = $cliente->planos->where('ativo', true)->map(function ($cp) {
            $validade = $cp->vencimento ?? $cp->data_fim;
            return [
                'id' => $cp->id,
                'plano_id' => $cp->plano_id,
                'plano_nome' => $cp->plano->nome ?? '-',
                'plano_valor' => $cp->plano->valor ?? 0,
                'data_inicio' => $cp->data_inicio?->format('Y-m-d'),
                'data_fim' => $cp->data_fim?->format('Y-m-d'),
                'vencimento' => $validade?->format('Y-m-d'),
                'vencimento_br' => $validade?->format('d/m/Y'),
                'dias_para_vencer' => $cp->dias_para_vencer,
                'expirado' => $cp->expirado,
                'pago' => (bool) $cp->pago,
                'valor_pago' => $cp->valor_pago,
                'valor_contratado' => (float) ($cp->valor_total ?? $cp->plano->valor ?? 0),
                'pendente_plano' => max(0, (float) ($cp->valor_total ?? $cp->plano->valor ?? 0) - (float) ($cp->valor_pago ?? 0)),
                'forma_pagamento' => $cp->forma_pagamento,
                'quotas' => $cp->saldo->map(fn($s) => [
                    'servico_id' => $s['servico_id'],
                    'servico_nome' => $cp->plano->quotas->where('servico_id', $s['servico_id'])->first()?->servico->nome ?? ('Serv#'.$s['servico_id']),
                    'quantidade' => $s['contratada'],
                    'base' => $s['base'] ?? $s['contratada'],
                    'bonus' => $s['bonus'] ?? 0,
                    'usada' => $s['usada'],
                    'restante' => $s['restante'],
                ])->values(),
                'total_contratada' => $cp->total_contratada,
                'total_usada' => $cp->total_usada,
                'total_restante' => $cp->total_restante,
            ];
        })->values();

        return response()->json(['cliente_id' => $cliente->id, 'planos' => $ativos]);
    }

    /**
     * Lança atendimento no Caixa com origem no agendamento.
     */
    private function registrarAtendimentoNoCaixa(Agendamento $ag, float $valor, string $descricao): void
    {
        $valor = round($valor, 2);
        if ($valor <= 0) return;
        $ag->loadMissing(['cliente']);
        $barbeariaId = $ag->barbearia_id ?? $ag->cliente?->barbearia_id ?? $this->tenantId();
        $dataStr = $ag->data instanceof Carbon ? $ag->data->format('Y-m-d') : Carbon::parse($ag->data)->format('Y-m-d');

        $caixa = Caixa::whereDate('data', $dataStr);
        if ($barbeariaId) {
            $caixa->where('barbearia_id', $barbeariaId);
        } elseif ($this->isTenantContext()) {
            $caixa->where('barbearia_id', $this->tenantId());
        }
        $caixa = $caixa->first();

        if (!$caixa) {
            $caixa = Caixa::create([
                'barbearia_id' => $barbeariaId,
                'data' => $dataStr,
                'saldo_inicial' => 0,
                'user_id_abertura' => Auth::guard('web')->id(),
            ]);
        }

        if (!$caixa->fechado) {
            $caixa->increment('total_entradas', $valor);
            $caixa->saldo_final = $caixa->saldo_inicial + $caixa->total_entradas - $caixa->total_saidas;
            $caixa->save();
        }

        CaixaMovimentacao::create([
            'barbearia_id' => $caixa->barbearia_id,
            'caixa_id' => $caixa->id,
            'tipo' => 'entrada',
            'valor' => $valor,
            'descricao' => $descricao,
            'origem_type' => Agendamento::class,
            'origem_id' => $ag->id,
            'user_id' => Auth::guard('web')->id(),
        ]);
    }

    /**
     * Registra pagamento (total ou parcial) do plano no Caixa.
     * Sem $valor: lança o valor_pago do vínculo (fluxo vincular/atualizar).
     * Com $valor: lança apenas esse valor (pagamento parcial / abate na sessão).
     */
    private function registrarPagamentoNoCaixa(ClientePlano $cp, ?float $valor = null, ?string $descricao = null, ?string $dataStr = null): void
    {
        $cp->load(['cliente', 'plano']);
        $valor = round($valor ?? (float) $cp->valor_pago, 2);
        if ($valor <= 0) return;
        $barbeariaId = $cp->barbearia_id ?? $cp->cliente?->barbearia_id ?? $this->tenantId();
        $dataStr = $dataStr ?? ($cp->pago_em ? Carbon::parse($cp->pago_em)->format('Y-m-d') : Carbon::now()->format('Y-m-d'));

        $caixa = Caixa::whereDate('data', $dataStr);
        if ($barbeariaId) {
            $caixa->where('barbearia_id', $barbeariaId);
        } elseif ($this->isTenantContext()) {
            $caixa->where('barbearia_id', $this->tenantId());
        }
        $caixa = $caixa->first();

        if (!$caixa) {
            $caixa = Caixa::create([
                'barbearia_id' => $barbeariaId,
                'data' => $dataStr,
                'saldo_inicial' => 0,
                'user_id_abertura' => Auth::guard('web')->id(),
            ]);
        }

        if (!$caixa->fechado) {
            $caixa->increment('total_entradas', $valor);
            $caixa->saldo_final = $caixa->saldo_inicial + $caixa->total_entradas - $caixa->total_saidas;
            $caixa->save();
        }

        CaixaMovimentacao::create([
            'barbearia_id' => $caixa->barbearia_id,
            'caixa_id' => $caixa->id,
            'tipo' => 'entrada',
            'valor' => $valor,
            'descricao' => $descricao ?? ("Plano {$cp->plano->nome} - {$cp->cliente->nome}" . ($cp->forma_pagamento ? " ({$cp->forma_pagamento})" : '')),
            'origem_type' => ClientePlano::class,
            'origem_id' => $cp->id,
            'user_id' => Auth::guard('web')->id(),
        ]);
    }

    /**
     * Pagar / pagar parcial: acumula no valor_pago, quita quando atinge o total
     * e lança cada pagamento no Caixa (igual ao de fisioterapeuta).
     */
    public function pagar(Request $request, ?Barbearia $barbearia = null, ?ClientePlano $clientesPlano = null)
    {
        abort_if(!$clientesPlano, 404);
        $data = $request->validate([
            'valor' => 'nullable|numeric|min:0',
            'forma_pagamento' => 'nullable|string|max:50',
            'confirmar' => 'boolean',
        ]);

        $clientesPlano->load(['cliente', 'plano']);
        $totalContratado = (float) ($clientesPlano->valor_total ?? $clientesPlano->plano?->valor ?? 0);
        $pendenteAntes = max(0, $totalContratado - (float) $clientesPlano->valor_pago);

        // Confirmar recebimento: valor já registrado, só faltava dar baixa.
        // Lança no caixa apenas o que ainda não foi lançado (evita duplicar).
        if ($request->boolean('confirmar') && !$clientesPlano->pago && $pendenteAntes <= 0.009 && (float) $clientesPlano->valor_pago > 0) {
            $registrado = (float) CaixaMovimentacao::where('origem_type', ClientePlano::class)->where('origem_id', $clientesPlano->id)->sum('valor');
            $aLancar = max(0, round((float) $clientesPlano->valor_pago - $registrado, 2));
            $clientesPlano->pago = true;
            $clientesPlano->pago_em = $clientesPlano->pago_em ?? now();
            $clientesPlano->save();
            if ($aLancar > 0) {
                $this->registrarPagamentoNoCaixa($clientesPlano, $aLancar, null, Carbon::now()->format('Y-m-d'));
            }
            $route = $this->isTenantContext()
                ? route('tenant.admin.clientes-planos.index', $this->getTenant()->slug)
                : route('admin.clientes-planos.index');
            $msgExtra = $aLancar > 0 ? " R$ " . number_format($aLancar, 2, ',', '.') . " lançado no Caixa." : " (valor já constava no Caixa).";
            return redirect()->to($route)->with('success', "Recebimento de R$ " . number_format((float) $clientesPlano->valor_pago, 2, ',', '.') . " confirmado para {$clientesPlano->cliente->nome}." . $msgExtra);
        }

        $request->validate(['valor' => 'required|numeric|min:0.01']);
        if ((float) $data['valor'] > $pendenteAntes + 0.009) {
            $msg = $pendenteAntes > 0.009
                ? 'O valor (R$ ' . number_format((float) $data['valor'], 2, ',', '.') . ') é maior que o débito restante (R$ ' . number_format($pendenteAntes, 2, ',', '.') . '). Não é permitido pagar a mais.'
                : 'Este plano já está quitado. Não é permitido pagar a mais.';
            return back()->withErrors(['valor' => $msg])->withInput();
        }
        $novoPago = round((float) $clientesPlano->valor_pago + (float) $data['valor'], 2);

        $clientesPlano->valor_pago = $novoPago;
        if (!empty($data['forma_pagamento'])) {
            $clientesPlano->forma_pagamento = $data['forma_pagamento'];
        }
        if ($totalContratado > 0 && $novoPago >= $totalContratado - 0.009) {
            $clientesPlano->pago = true;
            $clientesPlano->pago_em = $clientesPlano->pago_em ?? now();
        }
        $clientesPlano->save();

        $this->registrarPagamentoNoCaixa($clientesPlano, (float) $data['valor'], null, Carbon::now()->format('Y-m-d'));

        $falta = max(0, $totalContratado - $novoPago);
        $route = $this->isTenantContext()
            ? route('tenant.admin.clientes-planos.index', $this->getTenant()->slug)
            : route('admin.clientes-planos.index');

        $msg = "Pagamento de R$ " . number_format((float) $data['valor'], 2, ',', '.') . " registrado para {$clientesPlano->cliente->nome}" . (!empty($data['forma_pagamento']) ? " ({$data['forma_pagamento']})" : '') . '.';
        $msg .= $falta > 0.009 ? ' Resta R$ ' . number_format($falta, 2, ',', '.') . ' pendente.' : ' Dívida quitada!';

        return redirect()->to($route)->with('success', $msg);
    }
}
