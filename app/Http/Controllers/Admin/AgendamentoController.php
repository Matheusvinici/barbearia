<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TenantScoped;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Cliente;
use App\Models\Servico;
use App\Models\BloqueioAgenda;
use App\Models\Configuracao;
use App\Models\Caixa;
use App\Models\CaixaMovimentacao;
use App\Models\ClientePlano;
use App\Models\ClientePlanoUso;
use App\Livewire\Admin\BuscarCliente;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use App\Notifications\NovoAgendamentoBot;

class AgendamentoController extends Controller
{
    use TenantScoped;

    public function index()
    {
        $data = request('data', Carbon::today()->format('Y-m-d'));
        $visao = request('visao', 'semana');
        if (!in_array($visao, ['dia', 'semana', 'mes'])) {
            $visao = 'semana';
        }
        $barbeiroId = request('barbeiro_id');
        $barbeariaId = request('barbearia_id');

        $userBarbeiro = Auth::guard('web')->user()?->barbeiro;
        if (!$barbeiroId && $userBarbeiro) {
            $barbeiroId = $userBarbeiro->id;
        }

        try {
            $ref = Carbon::parse($data)->startOfDay();
        } catch (\Exception $e) {
            $ref = Carbon::today();
            $data = $ref->format('Y-m-d');
        }

        // Define período conforme visão
        if ($visao === 'dia') {
            $periodoInicio = $ref->copy()->startOfDay();
            $periodoFim = $ref->copy()->endOfDay();
            // segunda a domingo contendo a referência (para navegação / compat)
            $semanaInicio = $ref->copy()->startOfWeek(Carbon::MONDAY);
            $semanaFim = $ref->copy()->endOfWeek(Carbon::SUNDAY);
        } elseif ($visao === 'mes') {
            $mesInicio = $ref->copy()->startOfMonth();
            $mesFim = $ref->copy()->endOfMonth();
            // Grade seg→dom cobrindo o mês inteiro (inclui dias adjacentes)
            $periodoInicio = $mesInicio->copy()->startOfWeek(Carbon::MONDAY);
            $periodoFim = $mesFim->copy()->endOfWeek(Carbon::SUNDAY);
            $semanaInicio = $ref->copy()->startOfWeek(Carbon::MONDAY);
            $semanaFim = $ref->copy()->endOfWeek(Carbon::SUNDAY);
        } else {
            $visao = 'semana';
            $semanaInicio = $ref->copy()->startOfWeek(Carbon::MONDAY);
            $semanaFim = $ref->copy()->endOfWeek(Carbon::SUNDAY);
            $periodoInicio = $semanaInicio->copy()->startOfDay();
            $periodoFim = $semanaFim->copy()->endOfDay();
        }

        $applyScope = function ($query) use ($barbeariaId, $barbeiroId) {
            if ($this->isTenantContext()) {
                $query = $this->applyTenantScope($query);
            } elseif ($barbeariaId) {
                $query->where('barbearia_id', $barbeariaId);
            }
            if ($barbeiroId) {
                $query->where('barbeiro_id', $barbeiroId);
            }
            return $query;
        };

        $query = Agendamento::with(['barbeiro', 'cliente', 'cliente.planos.plano.quotas', 'cliente.planos.usos', 'servicos', 'clientePlano.plano'])
            ->whereBetween('data', [$periodoInicio->format('Y-m-d'), $periodoFim->format('Y-m-d')]);
        $query = $applyScope($query);

        $agendamentos = $query
            ->orderBy('data')
            ->orderByRaw("CASE status WHEN 'pendente' THEN 0 WHEN 'confirmado' THEN 1 WHEN 'cancelado' THEN 2 WHEN 'ausente' THEN 2 ELSE 3 END")
            ->orderBy('hora_inicio')
            ->get();

        // Agendamentos do dia de referência (para stats + visão dia)
        $agendamentosDia = $agendamentos->filter(fn ($a) => Carbon::parse($a->data)->format('Y-m-d') === $ref->format('Y-m-d'))->values();

        // Agrupamento por data Y-m-d (para semana/mês)
        $agendamentosPorData = $agendamentos->groupBy(fn ($a) => Carbon::parse($a->data)->format('Y-m-d'));

        // Dias da semana seg→dom contendo a referência
        $semanaDias = collect(range(0, 6))->map(fn ($i) => $semanaInicio->copy()->addDays($i))->values();

        // Grade do mês: semanas (cada uma com 7 dias seg→dom)
        $mesGrade = collect();
        if ($visao === 'mes') {
            $cursor = $periodoInicio->copy();
            while ($cursor->lte($periodoFim)) {
                $semana = collect(range(0, 6))->map(fn ($i) => $cursor->copy()->addDays($i))->values();
                $mesGrade->push($semana);
                $cursor->addDays(7);
            }
        }

        $barbeirosQuery = Barbeiro::where('ativo', true);
        $barbeariasQuery = Barbearia::orderBy('nome');

        if ($this->isTenantContext()) {
            $treeIds = $this->tenantIds();
            $barbeirosQuery->whereIn('barbearia_id', $treeIds);
            $barbeariasQuery->whereIn('id', $treeIds);
        } elseif (!Auth::guard('web')->user()?->isSuperAdmin()) {
            $ownedIds = Auth::guard('web')->user()?->ownedBarbearias()->get()
                ->flatMap(fn($b) => $b->tenantTreeIds())
                ->unique()->values()->toArray() ?? [];
            if (!empty($ownedIds)) {
                $barbeirosQuery->whereIn('barbearia_id', $ownedIds);
                $barbeariasQuery->whereIn('id', $ownedIds);
            }
        }

        $barbeiros = $barbeirosQuery->get();
        $servicos = Servico::where('ativo', true)->get();
        $barbearias = $barbeariasQuery->get();

        // Mapa para modal Realizar: evita lógica pesada no Blade + calcula excedente por agendamento
        $agPlanosMap = [];
        foreach ($agendamentos as $a) {
            $a->loadMissing(['servicos']);
            $pi = $a->clientePlano ?? $a->plano_info;
            if (!$pi || !$pi->plano) {
                $agPlanosMap[$a->id] = null;
                continue;
            }
            $pi->loadMissing(['plano.quotas.servico', 'usos']);
            $validade = $pi->vencimento ?? $pi->data_fim;
            // status por serviço para este agendamento
            $resumo = $a->resumo_plano;
            $contratadoInfo = (float) ($pi->valor_total ?? $pi->plano->valor ?? 0);
            $pendenteInfo = max(0, $contratadoInfo - (float) ($pi->valor_pago ?? 0));
            $agPlanosMap[$a->id] = [
                'id' => $pi->id,
                'plano_id' => $pi->plano_id,
                'plano_nome' => $pi->plano->nome ?? '',
                'vencimento_br' => $validade ? $validade->format('d/m/Y') : null,
                'vencimento' => $validade ? $validade->format('Y-m-d') : null,
                'dias_para_vencer' => $pi->dias_para_vencer,
                'expirado' => $pi->expirado,
                'pago' => (bool) $pi->pago,
                'valor_contratado' => $contratadoInfo,
                'valor_pago_plano' => (float) ($pi->valor_pago ?? 0),
                'pendente_plano' => $pendenteInfo,
                'total_contratada' => $pi->total_contratada,
                'total_restante' => $pi->total_restante,
                'dentro' => $resumo['dentro'],
                'valor_total' => $resumo['valor_total'],
                'valor_excedente' => $resumo['valor_excedente'],
                'valor_coberto' => $resumo['valor_coberto'],
                'qtd_excedente' => $resumo['qtd_excedente'],
                'qtd_dentro' => $resumo['qtd_dentro'],
                'servicos_status' => $resumo['servicos_status'],
                'quotas' => $pi->plano->quotas->map(function ($q) use ($pi) {
                    return [
                        'servico_id' => $q->servico_id,
                        'servico_nome' => $q->servico->nome ?? ('Serv#'.$q->servico_id),
                        'quantidade' => $q->quantidade,
                        'usada' => $pi->usos->where('servico_id', $q->servico_id)->count(),
                        'restante' => max(0, $q->quantidade - $pi->usos->where('servico_id', $q->servico_id)->count()),
                    ];
                })->values()->all(),
            ];
        }

        return view('admin.agendamentos.index', compact(
            'agendamentos', 'agendamentosDia', 'agendamentosPorData', 'semanaDias', 'semanaInicio', 'semanaFim',
            'mesGrade', 'periodoInicio', 'periodoFim', 'ref', 'visao',
            'barbeiros', 'servicos', 'barbearias', 'data', 'barbeiroId', 'barbeariaId', 'agPlanosMap'
        ));
    }

    public function create()
    {
        $barbeirosQuery = Barbeiro::where('ativo', true);
        $barbeariasQuery = Barbearia::orderBy('nome');
        $servicosQuery = Servico::where('ativo', true);

        if ($this->isTenantContext()) {
            $treeIds = $this->tenantIds();
            $barbeirosQuery->whereIn('barbearia_id', $treeIds);
            $barbeariasQuery->whereIn('id', $treeIds);
        } elseif (!Auth::guard('web')->user()?->isSuperAdmin()) {
            $ownedIds = Auth::guard('web')->user()?->ownedBarbearias()->get()
                ->flatMap(fn($b) => $b->tenantTreeIds())
                ->unique()->values()->toArray() ?? [];
            if (!empty($ownedIds)) {
                $barbeirosQuery->whereIn('barbearia_id', $ownedIds);
                $barbeariasQuery->whereIn('id', $ownedIds);
            }
        }

        $barbeiros = $barbeirosQuery->orderBy('nome')->get();
        $barbearias = $barbeariasQuery->get();
        $servicos = $servicosQuery->orderBy('nome')->get();

        return view('admin.agendamentos.create', compact('barbeiros', 'barbearias', 'servicos'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'barbearia_id' => 'nullable|exists:barbearias,id',
            'barbeiro_id' => 'required|exists:barbeiros,id',
            'cliente_id' => 'nullable|exists:clientes,id',
            'cliente_nome_manual' => 'nullable|string|max:255',
            'cliente_telefone_manual' => 'nullable|string|max:20',
            'cliente_data_nascimento' => 'nullable|date',
            'nome_cliente' => 'nullable|string|max:255',
            'telefone_cliente' => 'nullable|string|max:20',
            'servico_ids' => 'required|array',
            'servico_ids.*' => 'exists:servicos,id',
            'data' => 'required|date',
            'hora_inicio' => 'required',
            'hora_fim_manual' => 'nullable',
            'forma_pagamento' => 'nullable|string|max:50',
            'usar_plano' => 'boolean',
            'encaixe' => 'boolean',
            'cliente_plano_id' => 'nullable|exists:cliente_plano,id',
            'observacoes' => 'nullable|string',
        ]);

        // Resolver cliente: aceita cliente_id existente OU nome/telefone manual (telefone opcional)
        $clienteId = $data['cliente_id'] ?? null;
        // Unidade resolvida primeiro para reaproveitar/criar cliente na unidade certa
        $barbeariaResolvida = $data['barbearia_id'] ?? $this->tenantId();
        if (!$clienteId) {
            $nomeManual = trim($data['cliente_nome_manual'] ?? $data['nome_cliente'] ?? $request->input('cliente_nome_manual') ?? $request->input('nome_cliente') ?? '');
            $telManualRaw = $data['cliente_telefone_manual'] ?? $data['telefone_cliente'] ?? $request->input('cliente_telefone_manual') ?? $request->input('telefone_cliente') ?? '';
            $telManual = preg_replace('/\D/', '', (string) $telManualRaw);
            $dataNasc = $data['cliente_data_nascimento'] ?? null;

            if ($nomeManual === '') {
                return back()->withErrors(['cliente_id' => 'Informe o cliente: selecione um existente ou digite o nome.'])->withInput();
            }

            // Se telefone foi informado, tenta reaproveitar cliente existente pelo telefone
            // 1) mesma unidade, 2) qualquer unidade (legado com barbearia_id null)
            // Variantes com/sem DDI 55: "5587..." x "87..." é o mesmo número
            // e não deve gerar um segundo cadastro.
            if ($telManual !== '' && strlen($telManual) >= 10) {
                $telVariants = BuscarCliente::phoneVariants($telManual);
                $clienteExistente = null;
                if ($barbeariaResolvida) {
                    $clienteExistente = Cliente::whereIn('telefone', $telVariants)
                        ->where('barbearia_id', $barbeariaResolvida)
                        ->first();
                }
                if (!$clienteExistente) {
                    $clienteExistente = Cliente::whereIn('telefone', $telVariants)->first();
                }
                if ($clienteExistente) {
                    $clienteId = $clienteExistente->id;
                    // Preenche data de nascimento se o cadastro antigo não tinha e foi informada agora
                    if ($dataNasc && empty($clienteExistente->data_nascimento)) {
                        try { $clienteExistente->update(['data_nascimento' => $dataNasc]); } catch (\Throwable $e) {}
                    }
                } else {
                    try {
                        $cliente = Cliente::create([
                            'nome' => $nomeManual,
                            // Grava sem DDI 55 para não gerar duplicado do mesmo número
                            'telefone' => BuscarCliente::phoneKey($telManual) ?: $telManual,
                            'data_nascimento' => $dataNasc,
                            'barbearia_id' => $barbeariaResolvida,
                        ]);
                        $clienteId = $cliente->id;
                    } catch (\Illuminate\Database\QueryException $e) {
                        // Corrida ou resíduo de unique: reaproveita o existente
                        $clienteExistente = Cliente::whereIn('telefone', $telVariants)->first();
                        if ($clienteExistente) {
                            $clienteId = $clienteExistente->id;
                        } else {
                            throw $e;
                        }
                    }
                }
            } else {
                // Telefone opcional/ausente: gera telefone único fictício para satisfazer constraint unique
                $telDummy = $telManual !== '' ? $telManual : '999' . time() . rand(100, 999);
                // Garante unicidade
                $attempts = 0;
                while (Cliente::where('telefone', $telDummy)->exists() && $attempts < 5) {
                    $telDummy = '999' . time() . rand(100, 999) . $attempts;
                    $attempts++;
                }
                // Se ainda existir, adiciona microtime
                if (Cliente::where('telefone', $telDummy)->exists()) {
                    $telDummy = '999' . microtime(true) * 10000 . rand(10, 99);
                    $telDummy = substr(preg_replace('/\D/', '', $telDummy), 0, 20);
                }
                $cliente = Cliente::create([
                    'nome' => $nomeManual,
                    'telefone' => $telDummy,
                    'data_nascimento' => $data['cliente_data_nascimento'] ?? null,
                    'barbearia_id' => $barbeariaResolvida,
                ]);
                $clienteId = $cliente->id;
            }
        }
        // Cliente já selecionado do banco: se veio data para atualizar e o cadastro estava sem, preenche
        if ($clienteId && !empty($data['cliente_data_nascimento'])) {
            try {
                $cExist = Cliente::find($clienteId);
                if ($cExist && empty($cExist->data_nascimento)) {
                    $cExist->update(['data_nascimento' => $data['cliente_data_nascimento']]);
                }
            } catch (\Throwable $e) {}
        }

        if ($this->isTenantContext() && empty($data['barbearia_id'])) {
            $data['barbearia_id'] = $this->tenantId();
        }

        $servicos = Servico::whereIn('id', $data['servico_ids'])->get();
        $totalMinutos = (int) $servicos->sum('duracao_minutos');
        if ($totalMinutos <= 0) $totalMinutos = 30;
        $totalValor = $servicos->sum('preco');

        $horaInicio = Carbon::parse($data['data'] . ' ' . $data['hora_inicio']);
        $horaFim = $horaInicio->copy()->addMinutes((int) $totalMinutos);

        $encaixe = $request->boolean('encaixe');

        // Encaixe: cliente entrou entre horários, permite sobrepor e sinalizar só o intervalo
        if ($encaixe && $request->filled('hora_fim_manual')) {
            $hfManual = Carbon::parse($data['data'] . ' ' . $request->input('hora_fim_manual'));
            if ($hfManual <= $horaInicio) {
                return back()->withErrors(['hora_fim_manual' => 'Fim do encaixe deve ser depois da hora de início.'])->withInput();
            }
            $horaFim = $hfManual;
        }

        // Validação de conflito: evita sobreposição com agendamentos/bloqueios (mesma lógica de horariosDisponiveis).
        // Encaixes não geram conflito e não bloqueiam outros horários.
        $diaSemanaStore = Carbon::parse($data['data'])->dayOfWeek;
        if (!$encaixe) {
            $agendamentosDia = Agendamento::where('barbeiro_id', $data['barbeiro_id'])
                ->whereDate('data', $data['data'])
                ->where('encaixe', false)
                ->whereNotIn('status', ['cancelado', 'ausente'])
                ->get(['hora_inicio', 'hora_fim']);
            foreach ($agendamentosDia as $ag) {
                $hi = $ag->hora_inicio instanceof Carbon ? $ag->hora_inicio->format('H:i') : substr((string) $ag->hora_inicio, 0, 5);
                $hf = $ag->hora_fim instanceof Carbon ? $ag->hora_fim->format('H:i') : substr((string) $ag->hora_fim, 0, 5);
                $agIni = Carbon::parse($data['data'] . ' ' . $hi);
                $agFim = Carbon::parse($data['data'] . ' ' . $hf);
                if ($horaInicio < $agFim && $horaFim > $agIni) {
                    return back()->withErrors(['hora_inicio' => 'Horário conflita com outro agendamento (' . $hi . '-' . $hf . '). Escolha outro.'])->withInput();
                }
            }
            $bloqueiosDia = BloqueioAgenda::where('barbeiro_id', $data['barbeiro_id'])
                ->where(function ($q) use ($data) {
                    $q->whereDate('data', $data['data'])
                      ->orWhere('recorrente', true);
                })->get(['data', 'hora_inicio', 'hora_fim', 'recorrente', 'motivo']);
            foreach ($bloqueiosDia as $bl) {
                if ($bl->recorrente) {
                    $blDia = Carbon::parse($bl->data)->dayOfWeek;
                    if ($bl->data->format('Y-m-d') !== $data['data'] && $blDia !== $diaSemanaStore) {
                        continue;
                    }
                } else {
                    if ($bl->data->format('Y-m-d') !== $data['data']) continue;
                }
                $hi = $bl->hora_inicio instanceof Carbon ? $bl->hora_inicio->format('H:i') : substr((string) $bl->hora_inicio, 0, 5);
                $hf = $bl->hora_fim instanceof Carbon ? $bl->hora_fim->format('H:i') : substr((string) $bl->hora_fim, 0, 5);
                $blIni = Carbon::parse($data['data'] . ' ' . $hi);
                $blFim = Carbon::parse($data['data'] . ' ' . $hf);
                if ($horaInicio < $blFim && $horaFim > $blIni) {
                    return back()->withErrors(['hora_inicio' => 'Horário bloqueado (' . $hi . '-' . $hf . ($bl->motivo ? ' - ' . $bl->motivo : '') . '). Escolha outro.'])->withInput();
                }
            }
        }

        // Verifica se barbeiro atende no dia (se tem horários cadastrados mas não para este dia, bloqueia)
        $barbeiroCheck = Barbeiro::with('horarios')->find($data['barbeiro_id']);
        $horariosAtivos = $barbeiroCheck?->horarios->where('ativo', true);
        if ($horariosAtivos && $horariosAtivos->isNotEmpty()) {
            $temNoDia = $horariosAtivos->where('dia_semana', $diaSemanaStore)->isNotEmpty();
            if (!$temNoDia) {
                return back()->withErrors(['data' => 'Barbeiro não atende neste dia da semana. Escolha outro dia ou verifique a escala.'])->withInput();
            }
        }

        // Decide cliente_plano_id se usar_plano
        $clientePlanoId = $data['cliente_plano_id'] ?? null;
        $usarPlano = $request->boolean('usar_plano');
        if ($usarPlano && !$clientePlanoId && $clienteId) {
            $cli = Cliente::with(['planos.plano.quotas', 'planos.usos'])->find($clienteId);
            if ($cli) {
                // escolhe primeiro plano ativo e válido com saldo
                $candidato = $cli->planos->where('ativo', true)->filter(fn($cp)=> !$cp->expirado)->first();
                if ($candidato) $clientePlanoId = $candidato->id;
                else $clientePlanoId = $cli->planos->where('ativo', true)->first()?->id;
            }
        }

        $agendamento = Agendamento::create([
            'barbearia_id' => $data['barbearia_id'] ?? null,
            'barbeiro_id' => $data['barbeiro_id'],
            'cliente_id' => $clienteId,
            'cliente_plano_id' => $clientePlanoId,
            'data' => $data['data'],
            'forma_pagamento' => $data['forma_pagamento'] ?? ($usarPlano ? 'Plano' : null),
            'hora_inicio' => $horaInicio->format('H:i'),
            'hora_fim' => $horaFim->format('H:i'),
            'status' => 'pendente',
            'total' => $totalValor,
            'usar_plano' => $usarPlano,
            'encaixe' => $encaixe,
            'observacoes' => $data['observacoes'] ?? null,
            'created_by' => Auth::guard('web')->id(),
            'origem' => 'admin',
        ]);

        foreach ($servicos as $servico) {
            $agendamento->servicos()->attach($servico->id, [
                'preco_praticado' => $servico->preco,
            ]);
        }

        try {
            $adminUsers = \App\Models\User::all();
            Notification::send($adminUsers, new NovoAgendamentoBot($agendamento));
            if ($agendamento->barbeiro) {
                $agendamento->barbeiro->notify(new NovoAgendamentoBot($agendamento));
            }
        } catch (\Exception $e) {}

        $route = $this->isTenantContext()
            ? route('tenant.admin.agendamentos.index', [$this->getTenant()->slug, 'data' => $data['data']])
            : route('admin.agendamentos.index', ['data' => $data['data']]);

        return redirect()->to($route)->with('success', 'Agendamento criado com sucesso!');
    }

    private function getAgendamentoFromRoute(Request $request): Agendamento
    {
        $param = $request->route('agendamento');
        return $param instanceof Agendamento ? $param : Agendamento::findOrFail((int) $param);
    }

    public function show(Request $request)
    {
        $agendamento = $this->getAgendamentoFromRoute($request);
        $agendamento->load(['barbeiro', 'cliente', 'servicos', 'cliente.planos' => function ($q) {
            $q->where('ativo', true)->with('plano.quotas.servico');
        }, 'planoUso', 'clientePlano.plano.quotas.servico', 'clientePlano.usos']);
        // also ensure plano quotas are loaded for plano_info fallback
        if ($agendamento->clientePlano) {
            $agendamento->clientePlano->loadMissing(['plano.quotas.servico', 'usos']);
        } elseif ($agendamento->plano_info) {
            $agendamento->plano_info->loadMissing(['plano.quotas.servico', 'usos']);
        }
        return view('admin.agendamentos.show', compact('agendamento'));
    }

    public function edit(Request $request)
    {
        $agendamento = $this->getAgendamentoFromRoute($request);
        $agendamento->load('servicos');
        $barbeirosQuery = Barbeiro::where('ativo', true);
        $servicos = Servico::where('ativo', true)->get();

        if ($this->isTenantContext()) {
            $barbeirosQuery->whereIn('barbearia_id', $this->tenantIds());
        } elseif (!Auth::guard('web')->user()?->isSuperAdmin()) {
            $ownedIds = Auth::guard('web')->user()?->ownedBarbearias()->get()
                ->flatMap(fn($b) => $b->tenantTreeIds())
                ->unique()->values()->toArray() ?? [];
            if (!empty($ownedIds)) {
                $barbeirosQuery->whereIn('barbearia_id', $ownedIds);
            }
        }

        $barbeiros = $barbeirosQuery->get();

        return view('admin.agendamentos.form', compact('agendamento', 'barbeiros', 'servicos'));
    }

    public function update(Request $request)
    {
        $agendamento = $this->getAgendamentoFromRoute($request);
        $data = $request->validate([
            'barbeiro_id' => 'required|exists:barbeiros,id',
            'data' => 'required|date',
            'hora_inicio' => 'required',
            'servico_ids' => 'required|array',
            'servico_ids.*' => 'exists:servicos,id',
            'status' => 'required|in:pendente,confirmado,realizado,cancelado,ausente',
            'forma_pagamento' => 'nullable|string|max:50',
            'usar_plano' => 'boolean',
            'encaixe' => 'boolean',
            'cliente_plano_id' => 'nullable|exists:cliente_plano,id',
            'desconto' => 'nullable|boolean',
            'valor_desconto' => 'nullable|numeric|min:0',
            'bonificado' => 'nullable|boolean',
            'observacoes' => 'nullable|string',
        ]);

        $servicos = Servico::whereIn('id', $data['servico_ids'])->get();
        $totalMinutos = (int) $servicos->sum('duracao_minutos');
        if ($totalMinutos <= 0) $totalMinutos = 30;
        $totalValor = $servicos->sum('preco');

        $horaInicio = Carbon::parse($data['data'] . ' ' . $data['hora_inicio']);
        $horaFim = $horaInicio->copy()->addMinutes((int) $totalMinutos);

        if ($request->boolean('encaixe') && $request->filled('hora_fim_manual')) {
            $hfManual = Carbon::parse($data['data'] . ' ' . $request->input('hora_fim_manual'));
            if ($hfManual <= $horaInicio) {
                return back()->withErrors(['hora_fim_manual' => 'Fim do encaixe deve ser depois da hora de início.'])->withInput();
            }
            $horaFim = $hfManual;
        }

        $oldStatus = $agendamento->status;
        $oldBonificado = (bool) $agendamento->bonificado;
        $ehBonificadoUpd = $request->boolean('bonificado') || (($data['forma_pagamento'] ?? '') === 'Bonificado');

        $usarPlanoUpd = $ehBonificadoUpd ? false : $request->boolean('usar_plano');
        $clientePlanoIdUpd = $data['cliente_plano_id'] ?? $agendamento->cliente_plano_id;
        if ($usarPlanoUpd && !$clientePlanoIdUpd) {
            $cli = Cliente::with(['planos'])->find($agendamento->cliente_id);
            $clientePlanoIdUpd = $cli?->planos->where('ativo', true)->first()?->id;
        } elseif (!$usarPlanoUpd) {
            // se desmarcou, limpa
            if (!$request->has('usar_plano') || !$usarPlanoUpd) {
                // keep existing if not explicitly set? mas se forma_pagamento Plano, mantém
            }
        }

        $querDescontoUpd = $request->boolean('desconto');
        $valorDescontoReqUpd = max(0, (float) ($data['valor_desconto'] ?? 0));

        $agendamento->update([
            'barbeiro_id' => $data['barbeiro_id'],
            'data' => $data['data'],
            'hora_inicio' => $horaInicio->format('H:i'),
            'hora_fim' => $horaFim->format('H:i'),
            'status' => $data['status'],
            'total_original' => $totalValor,
            // total final (com desconto) recalculado abaixo após resumo do plano
            'total' => $ehBonificadoUpd ? 0 : $totalValor,
            'forma_pagamento' => $ehBonificadoUpd ? 'Bonificado' : ($data['forma_pagamento'] ?? ($usarPlanoUpd ? 'Plano' : null)),
            'bonificado' => $ehBonificadoUpd,
            'usar_plano' => $usarPlanoUpd,
            'encaixe' => $request->boolean('encaixe'),
            'cliente_plano_id' => $usarPlanoUpd ? $clientePlanoIdUpd : null,
            'desconto' => false,
            'valor_desconto' => 0,
            'observacoes' => $data['observacoes'] ?? null,
        ]);

        $agendamento->servicos()->detach();
        foreach ($servicos as $servico) {
            $agendamento->servicos()->attach($servico->id, [
                'preco_praticado' => $servico->preco,
            ]);
        }

        $agFresh = $agendamento->fresh()->load(['servicos', 'cliente', 'clientePlano.plano.quotas', 'clientePlano.usos']);
        // Bonificado: zera tudo, nunca entra no financeiro nem consome cota.
        if ($ehBonificadoUpd) {
            $agFresh->update([
                'total' => 0,
                'total_original' => (float) $totalValor,
                'desconto' => false,
                'valor_desconto' => 0,
                'usar_plano' => false,
                'cliente_plano_id' => null,
                'forma_pagamento' => 'Bonificado',
                'bonificado' => true,
            ]);
            $agFresh = $agFresh->fresh()->load(['servicos', 'cliente', 'clientePlano.plano.quotas', 'clientePlano.usos']);
            ClientePlanoUso::where('agendamento_id', $agFresh->id)->delete();
            $this->estornarCaixaAgendamento($agFresh);
            $route = $this->isTenantContext()
                ? route('tenant.admin.agendamentos.index', [$this->getTenant()->slug, 'data' => $agendamento->data->format('Y-m-d')])
                : route('admin.agendamentos.index', ['data' => $agendamento->data->format('Y-m-d')]);
            return redirect()->to($route)->with('success', 'Agendamento atualizado como Bonificado (sem lançamento no financeiro).');
        }
        // Calcula o valor final com desconto (mesma regra do realizar)
        $usarPlanoFresh = (bool) $agFresh->usar_plano;
        $valorCobrarUpd = (float) $totalValor;
        $descontoAplicadoUpd = false;
        $valorDescontoFinalUpd = 0.0;
        if ($usarPlanoFresh) {
            $resumoUpd = $agFresh->resumo_plano;
            if ($resumoUpd['tem_plano'] && !$resumoUpd['expirado'] && $resumoUpd['pago']) {
                if ($resumoUpd['dentro']) {
                    $valorCobrarUpd = 0;
                } else {
                    $base = (float) $resumoUpd['valor_excedente'];
                    $valorDescontoFinalUpd = $querDescontoUpd ? min($valorDescontoReqUpd, $base) : 0;
                    $descontoAplicadoUpd = $valorDescontoFinalUpd > 0;
                    $valorCobrarUpd = max(0, $base - $valorDescontoFinalUpd);
                }
            } else {
                $valorDescontoFinalUpd = $querDescontoUpd ? min($valorDescontoReqUpd, (float) $totalValor) : 0;
                $descontoAplicadoUpd = $valorDescontoFinalUpd > 0;
                $valorCobrarUpd = max(0, (float) $totalValor - $valorDescontoFinalUpd);
            }
        } else {
            $valorDescontoFinalUpd = $querDescontoUpd ? min($valorDescontoReqUpd, (float) $totalValor) : 0;
            $descontoAplicadoUpd = $valorDescontoFinalUpd > 0;
            $valorCobrarUpd = max(0, (float) $totalValor - $valorDescontoFinalUpd);
        }
        // Se usa plano e está dentro da cota, o total do agendamento zera (já pago via mensalidade);
        // senão o total passa a ser o valor cobrado (com desconto).
        // Para plano com excedente, mantém a soma dos serviços no total e guarda o cobrado só no caixa.
        if ($usarPlanoFresh) {
            $resumoCheck = $agFresh->resumo_plano;
            if ($resumoCheck['tem_plano'] && !$resumoCheck['expirado'] && $resumoCheck['pago'] && !$resumoCheck['dentro']) {
                // excedente: total continua sendo a soma, desconto só abate o caixa
                $agFresh->update(['total' => (float) $totalValor, 'total_original' => (float) $totalValor, 'desconto' => $descontoAplicadoUpd, 'valor_desconto' => $valorDescontoFinalUpd]);
            } elseif ($resumoCheck['tem_plano'] && !$resumoCheck['expirado'] && $resumoCheck['pago'] && $resumoCheck['dentro']) {
                $agFresh->update(['total' => 0, 'total_original' => (float) $totalValor, 'desconto' => false, 'valor_desconto' => 0]);
                $valorCobrarUpd = 0;
                $descontoAplicadoUpd = false;
                $valorDescontoFinalUpd = 0;
            } else {
                $agFresh->update(['total' => $valorCobrarUpd, 'total_original' => (float) $totalValor, 'desconto' => $descontoAplicadoUpd, 'valor_desconto' => $valorDescontoFinalUpd]);
            }
        } else {
            $agFresh->update(['total' => $valorCobrarUpd, 'total_original' => (float) $totalValor, 'desconto' => $descontoAplicadoUpd, 'valor_desconto' => $valorDescontoFinalUpd]);
        }
        $agFresh = $agFresh->fresh()->load(['servicos', 'cliente', 'clientePlano.plano.quotas', 'clientePlano.usos']);

        if ($data['status'] === 'realizado' && $oldStatus !== 'realizado') {
            // virou realizado agora: lança no caixa + registra uso do plano
            $usarPlano = (bool) $agFresh->usar_plano;
            if ($usarPlano) {
                $resumo = $agFresh->resumo_plano;
                if ($resumo['tem_plano'] && !$resumo['expirado'] && $resumo['pago']) {
                    if (!$resumo['dentro'] && $resumo['valor_excedente'] > 0) {
                        $final = max(0, (float) $resumo['valor_excedente'] - (float) ($agFresh->valor_desconto ?? 0));
                        if ($final > 0) {
                            $desc = "Serviço realizado (excedente plano {$resumo['plano_nome']}) - {$agFresh->cliente->nome}";
                            if ($agFresh->desconto) $desc .= " (desconto R$ " . number_format((float) $agFresh->valor_desconto, 2, ',', '.') . ")";
                            $this->registrarNoCaixa($agFresh, $final, $desc);
                        }
                    } elseif ($resumo['dentro']) {
                        // não cobra
                    } else {
                        $this->registrarNoCaixa($agFresh, null, $this->descricaoComDesconto($agFresh));
                    }
                } else {
                    $this->registrarNoCaixa($agFresh, null, $this->descricaoComDesconto($agFresh));
                }
                $this->registrarUsoPlano($agFresh);
            } else {
                $this->registrarNoCaixa($agFresh, null, $this->descricaoComDesconto($agFresh));
            }
        } elseif ($data['status'] === 'realizado' && $oldStatus === 'realizado') {
            // já era pago/realizado e foi editado: ajusta o caixa + ressincroniza uso do plano
            $this->ressincronizarUsoPlano($agFresh);
            $this->ajustarCaixaAgendamento($agFresh);
        } elseif ($oldStatus === 'realizado' && $data['status'] !== 'realizado') {
            // deixou de ser realizado: estorna caixa e libera cota
            ClientePlanoUso::where('agendamento_id', $agFresh->id)->delete();
            $this->estornarCaixaAgendamento($agFresh);
        }

        $route = $this->isTenantContext()
            ? route('tenant.admin.agendamentos.index', [$this->getTenant()->slug, 'data' => $agendamento->data->format('Y-m-d')])
            : route('admin.agendamentos.index', ['data' => $agendamento->data->format('Y-m-d')]);

        return redirect()->to($route)->with('success', 'Agendamento atualizado com sucesso!');
    }

    public function confirmar(Request $request)
    {
        $agendamento = $this->getAgendamentoFromRoute($request);
        if ($agendamento->status !== 'pendente') {
            return redirect()->back()->with('error', 'Agendamento não está pendente.');
        }
        $data = $request->validate(['forma_pagamento' => 'required|string|max:50']);
        $agendamento->update(['status' => 'confirmado', 'forma_pagamento' => $data['forma_pagamento']]);
        return redirect()->back()->with('success', 'Agendamento confirmado com sucesso!');
    }

    public function realizar(Request $request)
    {
        $agendamento = $this->getAgendamentoFromRoute($request);
        if (!in_array($agendamento->status, ['pendente', 'confirmado'])) {
            return redirect()->back()->with('error', 'Agendamento não pode ser realizado.');
        }
        $data = $request->validate([
            'forma_pagamento' => 'required|string|max:50',
            'usar_plano' => 'nullable|boolean',
            'cliente_plano_id' => 'nullable|exists:cliente_plano,id',
            'desconto' => 'nullable|boolean',
            'valor_desconto' => 'nullable|numeric|min:0',
            'valor_abate' => 'nullable|numeric|min:0',
            'bonificado' => 'nullable|boolean',
        ]);
        $ehBonificado = $request->boolean('bonificado') || (($data['forma_pagamento'] ?? null) === 'Bonificado');
        if ($ehBonificado) {
            $totalOriginal = (float) $agendamento->total;
            $agendamento->update([
                'status' => 'realizado',
                'forma_pagamento' => 'Bonificado',
                'bonificado' => true,
                'usar_plano' => false,
                'cliente_plano_id' => null,
                'desconto' => false,
                'valor_desconto' => 0,
                'total_original' => $totalOriginal,
                'total' => 0,
            ]);
            // Bonificado nunca entra no financeiro nem consome cota do plano.
            // Garante que não sobrou movimentação antiga (caso raro de re-realizar).
            $this->estornarCaixaAgendamento($agendamento->fresh());
            ClientePlanoUso::where('agendamento_id', $agendamento->id)->delete();
            return redirect()->back()->with('success', 'Serviço realizado como Bonificado (sem lançamento no financeiro).');
        }
        $usarPlano = $request->boolean('usar_plano', $agendamento->usar_plano);
        if (($data['forma_pagamento'] ?? null) === 'Plano') {
            $usarPlano = true;
        }
        // Desconto só vale para quem NÃO usa plano (ou excedente). Se plano cobre tudo, ignora.
        $querDesconto = $request->boolean('desconto');
        $valorDescontoReq = max(0, (float) ($data['valor_desconto'] ?? 0));
        $totalOriginal = (float) $agendamento->total;
        $clientePlanoId = $data['cliente_plano_id'] ?? $agendamento->cliente_plano_id;
        if ($usarPlano && !$clientePlanoId) {
            $clientePlanoId = $agendamento->plano_info?->id;
        }
        $agendamento->update([
            'status' => 'realizado',
            'forma_pagamento' => $data['forma_pagamento'],
            'bonificado' => false,
            'usar_plano' => $usarPlano,
            'cliente_plano_id' => $usarPlano ? $clientePlanoId : $agendamento->cliente_plano_id,
        ]);
        $agFresh = $agendamento->fresh()->load(['servicos', 'cliente', 'clientePlano.plano', 'clientePlano.usos']);
        // Calcula valor a cobrar no caixa (com desconto quando houver)
        $descontoAplicado = false;
        $valorDescontoFinal = 0.0;
        if ($usarPlano) {
            $resumo = $agFresh->resumo_plano;
            if ($resumo['tem_plano'] && !$resumo['expirado'] && $resumo['pago']) {
                if ($resumo['dentro']) {
                    // tudo coberto, não lança nada (desconto irrelevante)
                } else {
                    $valorExcedente = (float) $resumo['valor_excedente'];
                    if ($valorExcedente > 0) {
                        $valorDescontoFinal = $querDesconto ? min($valorDescontoReq, $valorExcedente) : 0;
                        $descontoAplicado = $valorDescontoFinal > 0;
                        $valorCobrar = max(0, $valorExcedente - $valorDescontoFinal);
                        $desc = "Serviço realizado (excedente plano {$resumo['plano_nome']}) - {$agFresh->cliente->nome}";
                        if ($descontoAplicado) $desc .= " (desconto R$ " . number_format($valorDescontoFinal, 2, ',', '.') . ")";
                        if ($valorCobrar > 0) {
                            $this->registrarNoCaixa($agFresh, $valorCobrar, $desc);
                        }
                        $agFresh->update([
                            'total_original' => $totalOriginal,
                            'desconto' => $descontoAplicado,
                            'valor_desconto' => $valorDescontoFinal,
                        ]);
                    }
                }
            } else {
                // plano inválido (vencido/não pago/sem cota) => cobra total (com desconto se houver)
                $valorDescontoFinal = $querDesconto ? min($valorDescontoReq, $totalOriginal) : 0;
                $descontoAplicado = $valorDescontoFinal > 0;
                $valorCobrar = max(0, $totalOriginal - $valorDescontoFinal);
                $agFresh->update([
                    'total_original' => $totalOriginal,
                    'total' => $valorCobrar,
                    'desconto' => $descontoAplicado,
                    'valor_desconto' => $valorDescontoFinal,
                ]);
                $agFresh = $agFresh->fresh()->load(['servicos', 'cliente']);
                $this->registrarNoCaixa($agFresh, null, $this->descricaoComDesconto($agFresh));
            }
        } else {
            $valorDescontoFinal = $querDesconto ? min($valorDescontoReq, $totalOriginal) : 0;
            $descontoAplicado = $valorDescontoFinal > 0;
            $valorCobrar = max(0, $totalOriginal - $valorDescontoFinal);
            $agFresh->update([
                'total_original' => $totalOriginal,
                'total' => $valorCobrar,
                'desconto' => $descontoAplicado,
                'valor_desconto' => $valorDescontoFinal,
            ]);
            $agFresh = $agFresh->fresh()->load(['servicos', 'cliente']);
            $this->registrarNoCaixa($agFresh, null, $this->descricaoComDesconto($agFresh));
        }
        if ($usarPlano) {
            $this->registrarUsoPlano($agFresh);
        }
        // Valor recebido na sessão abate o débito do plano e entra no Caixa (igual fisio)
        $msgAbate = '';
        $valorAbateReq = max(0, (float) ($data['valor_abate'] ?? 0));
        if ($usarPlano && $valorAbateReq > 0.009 && $agFresh->clientePlano) {
            $vinc = $agFresh->clientePlano->fresh()->load(['cliente', 'plano']);
            $contratado = (float) ($vinc->valor_total ?? $vinc->plano?->valor ?? 0);
            $pendente = max(0, $contratado - (float) ($vinc->valor_pago ?? 0));
            if ($pendente > 0.009) {
                $abate = min($valorAbateReq, $pendente);
                $vinc->valor_pago = round((float) $vinc->valor_pago + $abate, 2);
                if ($contratado > 0 && (float) $vinc->valor_pago >= $contratado - 0.009) {
                    $vinc->pago = true;
                    $vinc->pago_em = $vinc->pago_em ?? now();
                }
                $vinc->save();
                $this->registrarPagamentoPlanoNoCaixa($vinc, $abate, "Plano {$vinc->plano->nome} - {$vinc->cliente->nome} (recebido na sessão " . now()->format('d/m/Y') . ($data['forma_pagamento'] && $data['forma_pagamento'] !== 'Plano' ? " - {$data['forma_pagamento']}" : '') . ')');
                $faltaDepois = max(0, $contratado - (float) $vinc->valor_pago);
                $msgAbate = ' Abatido R$ ' . number_format($abate, 2, ',', '.') . ' do plano' . ($faltaDepois > 0.009 ? ' (restam R$ ' . number_format($faltaDepois, 2, ',', '.') . ').' : ' (plano quitado!).');
            }
        }
        // mensagem diferenciada
        $msg = 'Serviço realizado com sucesso!';
        $agMsg = $agFresh->fresh();
        if ($usarPlano && isset($resumo)) {
            if ($resumo['tem_plano'] && !$resumo['expirado'] && $resumo['pago']) {
                if ($resumo['dentro']) {
                    $msg = 'Serviço realizado com plano (sem cobrança, dentro da cota).';
                } elseif ($resumo['valor_excedente'] > 0) {
                    $final = max(0, (float) $resumo['valor_excedente'] - (float) ($agMsg->valor_desconto ?? 0));
                    $msg = 'Serviço realizado! Excedente de R$ ' . number_format($final, 2, ',', '.') . ' lançado no caixa.';
                    if ($agMsg->desconto) $msg .= ' (desconto aplicado).';
                }
            }
        } elseif ($agMsg->desconto && (float) $agMsg->valor_desconto > 0) {
            $msg = 'Serviço realizado com desconto de R$ ' . number_format((float) $agMsg->valor_desconto, 2, ',', '.')
                . '! Valor final R$ ' . number_format((float) $agMsg->total, 2, ',', '.') . ' lançado no caixa.';
        }
        return redirect()->back()->with('success', $msg . $msgAbate);
    }

    public function cancelar(Request $request)
    {
        $agendamento = $this->getAgendamentoFromRoute($request);
        // Realizado (já pago, com baixa no caixa) e já cancelado não podem ser cancelados.
        // Cancelamento nunca movimenta o financeiro.
        if (in_array($agendamento->status, ['realizado', 'cancelado'])) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Agendamento não pode ser cancelado.'], 422);
            }
            return redirect()->back()->with('error', 'Agendamento não pode ser cancelado.');
        }
        $agendamento->update(['status' => 'cancelado']);
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => 'Agendamento cancelado. Movido para Cancelados.', 'id' => $agendamento->id, 'status' => 'cancelado']);
        }
        return redirect()->back()->with('success', 'Agendamento cancelado. Movido para a aba Cancelados.');
    }

    public function destroy(Request $request)
    {
        $agendamento = $this->getAgendamentoFromRoute($request);
        $agendamento->servicos()->detach();
        $agendamento->delete();
        return response()->json(['success' => true, 'message' => 'Agendamento excluído com sucesso']);
    }

    public function horariosDisponiveis(Request $request)
    {
        $request->validate([
            'barbeiro_id' => 'required|exists:barbeiros,id',
            'data' => 'required|date',
            'servico_ids' => 'nullable|array',
            'servico_ids.*' => 'exists:servicos,id',
            'encaixe' => 'boolean',
            'permitir_passado' => 'boolean',
        ]);

        $data = $request->data;
        $barbeiroId = $request->barbeiro_id;
        $diaSemana = Carbon::parse($data)->dayOfWeek;

        $encaixe = $request->boolean('encaixe');
        $permitirPassado = $request->boolean('permitir_passado');

        // Encaixes não contam como conflito nem bloqueiam horários normais
        $agendamentos = Agendamento::where('barbeiro_id', $barbeiroId)
            ->whereDate('data', $data)
            ->where('encaixe', false)
            ->whereNotIn('status', ['cancelado', 'ausente'])
            ->get(['hora_inicio', 'hora_fim']);

        // Bloqueios: considera data exata + recorrentes semanais (mesmo dia da semana)
        $bloqueiosQuery = BloqueioAgenda::where('barbeiro_id', $barbeiroId)
            ->where(function ($q) use ($data) {
                $q->whereDate('data', $data)
                  ->orWhere('recorrente', true);
            })
            ->get(['data', 'hora_inicio', 'hora_fim', 'recorrente']);

        $bloqueios = $bloqueiosQuery->filter(function ($bl) use ($data, $diaSemana) {
            if ($bl->recorrente) {
                // Se é recorrente, verifica se o dia da semana bate
                $blDia = Carbon::parse($bl->data)->dayOfWeek;
                // Se a data do bloqueio é a mesma que a consultada, sempre considera
                if ($bl->data->format('Y-m-d') === $data) {
                    return true;
                }
                return $blDia === $diaSemana;
            }
            return $bl->data->format('Y-m-d') === $data;
        })->values();

        $barbeiro = Barbeiro::with('horarios')->find($barbeiroId);
        $horariosBarbeiro = $barbeiro?->horarios->where('ativo', true);
        $periodos = $horariosBarbeiro?->where('dia_semana', $diaSemana);

        $faixas = [];
        if ($periodos && $periodos->isNotEmpty()) {
            foreach ($periodos as $p) {
                $hi = $p->hora_inicio instanceof Carbon ? $p->hora_inicio->format('H:i') : (is_string($p->hora_inicio) ? substr($p->hora_inicio, 0, 5) : Carbon::parse($p->hora_inicio)->format('H:i'));
                $hf = $p->hora_fim instanceof Carbon ? $p->hora_fim->format('H:i') : (is_string($p->hora_fim) ? substr($p->hora_fim, 0, 5) : Carbon::parse($p->hora_fim)->format('H:i'));
                $faixas[] = ['inicio' => $hi, 'fim' => $hf];
            }
        } elseif ($horariosBarbeiro && $horariosBarbeiro->isNotEmpty()) {
            // Barbeiro tem horário cadastrado mas não atende neste dia
            return response()->json([]);
        } else {
            // Fallback: tenta usar horários da barbearia do barbeiro ou global
            $barbearia = $barbeiro?->barbearia;
            // Tenta buscar faixas agregadas de BarbeiroHorario da barbearia (como no wizard)
            $horariosDaBarbearia = collect();
            if ($barbearia) {
                $horariosDaBarbearia = \App\Models\BarbeiroHorario::where('ativo', true)
                    ->whereHas('barbeiro', function ($q) use ($barbearia) {
                        $q->where('ativo', true)
                          ->where(function ($q2) use ($barbearia) {
                              $q2->where('barbearia_id', $barbearia->id)->orWhereNull('barbearia_id');
                          });
                    })
                    ->where('dia_semana', $diaSemana)
                    ->get(['hora_inicio', 'hora_fim']);
            }

            if ($horariosDaBarbearia->isNotEmpty()) {
                $ab = $horariosDaBarbearia->min('hora_inicio');
                $fe = $horariosDaBarbearia->max('hora_fim');
                $abStr = $ab instanceof Carbon ? $ab->format('H:i') : substr((string) $ab, 0, 5);
                $feStr = $fe instanceof Carbon ? $fe->format('H:i') : substr((string) $fe, 0, 5);
                $faixas[] = ['inicio' => $abStr, 'fim' => $feStr];
            } else {
                // Verifica dias de funcionamento da barbearia / global
                if ($barbearia) {
                    $diasFunc = array_map('intval', explode(',', $barbearia->dias_funcionamento ?? Configuracao::get('dias_funcionamento', '1,2,3,4,5,6')));
                    if (!in_array($diaSemana, $diasFunc)) {
                        return response()->json([]);
                    }
                    $faixas[] = [
                        'inicio' => $barbearia->horario_abertura ?? Configuracao::get('horario_abertura', '08:00'),
                        'fim' => $barbearia->horario_fechamento ?? Configuracao::get('horario_fechamento', '18:00'),
                    ];
                } else {
                    $diasFunc = array_map('intval', explode(',', Configuracao::get('dias_funcionamento', '1,2,3,4,5,6')));
                    if (!in_array($diaSemana, $diasFunc)) {
                        return response()->json([]);
                    }
                    $faixas[] = [
                        'inicio' => Configuracao::get('horario_abertura', '08:00'),
                        'fim' => Configuracao::get('horario_fechamento', '18:00'),
                    ];
                }
            }
        }

        // Merge faixas contíguas (ex: 14:00-18:00 + 18:00-22:00 => 14:00-22:00) para serviços que atravessam períodos
        usort($faixas, fn($a,$b) => strcmp($a['inicio'], $b['inicio']));
        $merged = [];
        foreach ($faixas as $f) {
            if (empty($merged)) {
                $merged[] = $f;
            } else {
                $lastIdx = count($merged)-1;
                $lastFim = $merged[$lastIdx]['fim'];
                // Se a próxima faixa começa <= fim da anterior (contígua ou sobreposta), mescla
                if ($f['inicio'] <= $lastFim) {
                    if ($f['fim'] > $lastFim) $merged[$lastIdx]['fim'] = $f['fim'];
                } else {
                    $merged[] = $f;
                }
            }
        }
        $faixas = $merged;

        // Intervalo e duração do serviço (para checar se cabe no slot)
        $barbeariaIntervalo = $barbeiro?->barbearia?->intervalo_minutos ?? null;
        $intervalo = (int) ($barbeariaIntervalo ?? Configuracao::get('intervalo_minutos', '30'));

        $duracaoServico = null;
        if ($request->filled('servico_ids')) {
            $duracaoServico = (int) Servico::whereIn('id', $request->servico_ids)->sum('duracao_minutos');
            if ($duracaoServico <= 0) {
                $duracaoServico = $intervalo;
            }
        }
        $slotDuracao = (int) ($duracaoServico ?: $intervalo);

        $agora = Carbon::now();
        $hoje = $agora->format('Y-m-d');

        $horarios = [];
        foreach ($faixas as $faixa) {
            $inicio = Carbon::parse($data . ' ' . $faixa['inicio']);
            $fim = Carbon::parse($data . ' ' . $faixa['fim']);

            while ($inicio->copy()->addMinutes($slotDuracao) <= $fim || ($slotDuracao === $intervalo && $inicio < $fim)) {
                // Se for hoje, ignora horários já passados (igual wizard/bot), exceto em modo encaixe/permitir horário passado
                if (!$encaixe && !$permitirPassado && $data === $hoje && $inicio <= $agora) {
                    $inicio->addMinutes($intervalo);
                    continue;
                }

                // Para slot com duração custom, garante que o fim do serviço não ultrapasse o fim da faixa
                $fimSlot = $inicio->copy()->addMinutes($slotDuracao);
                if ($fimSlot > $fim) {
                    $inicio->addMinutes($intervalo);
                    continue;
                }

                $disponivel = true;

                if (!$encaixe) {
                    foreach ($agendamentos as $ag) {
                        $hi = $ag->hora_inicio instanceof Carbon ? $ag->hora_inicio->format('H:i') : (string) $ag->hora_inicio;
                        $hf = $ag->hora_fim instanceof Carbon ? $ag->hora_fim->format('H:i') : (string) $ag->hora_fim;
                        $agInicio = Carbon::parse($data . ' ' . substr($hi, 0, 5));
                        $agFim = Carbon::parse($data . ' ' . substr($hf, 0, 5));
                        if ($inicio < $agFim && $fimSlot > $agInicio) {
                            $disponivel = false;
                            break;
                        }
                    }
                }

                if ($disponivel && !$encaixe) {
                    foreach ($bloqueios as $bl) {
                        $hi = $bl->hora_inicio instanceof Carbon ? $bl->hora_inicio->format('H:i') : (string) $bl->hora_inicio;
                        $hf = $bl->hora_fim instanceof Carbon ? $bl->hora_fim->format('H:i') : (string) $bl->hora_fim;
                        $blInicio = Carbon::parse($data . ' ' . substr($hi, 0, 5));
                        $blFim = Carbon::parse($data . ' ' . substr($hf, 0, 5));
                        if ($inicio < $blFim && $fimSlot > $blInicio) {
                            $disponivel = false;
                            break;
                        }
                    }
                }

                if ($disponivel) {
                    $horarios[] = $inicio->format('H:i');
                }

                $inicio->addMinutes($intervalo);
            }
        }

        sort($horarios);

        return response()->json(array_values(array_unique($horarios)));
    }

    private function descricaoComDesconto(Agendamento $agendamento): string
    {
        $base = ($agendamento->bonificado ? 'Serviço bonificado - ' : 'Serviço realizado - ') . $agendamento->cliente->nome;
        if ($agendamento->desconto && (float) $agendamento->valor_desconto > 0) {
            $base .= " (desconto R$ " . number_format((float) $agendamento->valor_desconto, 2, ',', '.') . ")";
        }
        return $base;
    }

    private function registrarUsoPlano(Agendamento $ag)
    {
        if ((bool) ($ag->bonificado ?? false)) return;
        $ag->load(['cliente.planos.plano.quotas', 'cliente.planos.usos', 'servicos', 'clientePlano.plano.quotas', 'clientePlano.usos']);
        $cp = $ag->clientePlano ?? $ag->cliente?->planos?->where('ativo', true)->first();
        // Se cliente tem múltiplos planos, tenta achar o que cobre o serviço
        if (!$cp) return;
        if (!$cp->pago || $cp->expirado || !$cp->ativo) return;
        // Evita duplicidade
        if (ClientePlanoUso::where('agendamento_id', $ag->id)->exists()) return;

        foreach ($ag->servicos as $servico) {
            // Só desconta se o serviço está dentro da cota efetiva (base + bônus)
            if (!$cp->isServicoDentroDaCota($servico->id)) continue;
            ClientePlanoUso::create([
                'cliente_plano_id' => $cp->id,
                'agendamento_id' => $ag->id,
                'servico_id' => $servico->id,
                'usado_em' => now(),
            ]);
            // Recarrega usos para o próximo serviço do mesmo agendamento respeitar o saldo
            $cp->load('usos');
        }
    }

    private function ressincronizarUsoPlano(Agendamento $ag): void
    {
        ClientePlanoUso::where('agendamento_id', $ag->id)->delete();
        if ($ag->usar_plano) {
            $this->registrarUsoPlano($ag->fresh()->load(['servicos', 'cliente', 'clientePlano.plano.quotas', 'clientePlano.usos']));
        }
    }

    private function valorCobradoCaixa(Agendamento $ag): float
    {
        if ((bool) ($ag->bonificado ?? false)) return 0.0;
        $ag->loadMissing(['servicos', 'clientePlano.plano.quotas', 'clientePlano.usos']);
        if ($ag->usar_plano) {
            $resumo = $ag->resumo_plano;
            if ($resumo['tem_plano'] && !$resumo['expirado'] && $resumo['pago']) {
                if ($resumo['dentro']) return 0.0;
                return max(0, (float) $resumo['valor_excedente'] - (float) ($ag->valor_desconto ?? 0));
            }
            return max(0, (float) $ag->total - 0);
        }
        return max(0, (float) $ag->total);
    }

    private function ajustarCaixaAgendamento(Agendamento $ag): void
    {
        $novo = $this->valorCobradoCaixa($ag);
        $mov = CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $ag->id)->first();
        $dataStr = $ag->data instanceof Carbon ? $ag->data->format('Y-m-d') : Carbon::parse($ag->data)->format('Y-m-d');
        if ($mov && $mov->caixa && $mov->caixa->data?->format('Y-m-d') !== $dataStr) {
            // mudou de data: estorna do caixa antigo e lança no novo
            $this->estornarCaixaAgendamento($ag, $mov);
            $mov = null;
        }
        if ($novo <= 0) {
            if ($mov) $this->estornarCaixaAgendamento($ag, $mov);
            return;
        }
        if ($mov) {
            $caixa = $mov->caixa;
            $diff = $novo - (float) $mov->valor;
            $desc = $this->descricaoComDesconto($ag);
            if ($ag->usar_plano) {
                $resumo = $ag->resumo_plano;
                $desc = "Serviço realizado (excedente plano {$resumo['plano_nome']}) - {$ag->cliente->nome}";
                if ($ag->desconto) $desc .= " (desconto R$ " . number_format((float) $ag->valor_desconto, 2, ',', '.') . ")";
            }
            $mov->update(['valor' => $novo, 'descricao' => $desc]);
            if ($caixa && !$caixa->fechado && abs($diff) > 0.0001) {
                $caixa->increment('total_entradas', $diff);
                $caixa->saldo_final = $caixa->saldo_inicial + $caixa->total_entradas - $caixa->total_saidas;
                $caixa->save();
            }
        } else {
            $desc = $this->descricaoComDesconto($ag);
            if ($ag->usar_plano) {
                $resumo = $ag->resumo_plano;
                if (($resumo['valor_excedente'] ?? 0) > 0) {
                    $desc = "Serviço realizado (excedente plano {$resumo['plano_nome']}) - {$ag->cliente->nome}";
                    if ($ag->desconto) $desc .= " (desconto R$ " . number_format((float) $ag->valor_desconto, 2, ',', '.') . ")";
                    $this->registrarNoCaixa($ag, $novo, $desc);
                    return;
                }
            }
            $this->registrarNoCaixa($ag, $novo, $desc);
        }
    }

    private function estornarCaixaAgendamento(Agendamento $ag, ?CaixaMovimentacao $mov = null): void
    {
        $mov ??= CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $ag->id)->first();
        if (!$mov) return;
        $caixa = $mov->caixa;
        if ($caixa && !$caixa->fechado) {
            $caixa->decrement('total_entradas', (float) $mov->valor);
            $caixa->saldo_final = $caixa->saldo_inicial + $caixa->total_entradas - $caixa->total_saidas;
            $caixa->save();
        }
        $mov->delete();
    }

    private function registrarNoCaixa(Agendamento $agendamento, ?float $valorOverride = null, ?string $descricaoOverride = null)
    {
        if ((bool) ($agendamento->bonificado ?? false)) return;
        $valor = $valorOverride ?? (float) $agendamento->total;
        if ($valor <= 0) return;
        $descricao = $descricaoOverride ?? "Serviço realizado - {$agendamento->cliente->nome}";
        $dataStr = $agendamento->data instanceof Carbon
            ? $agendamento->data->format('Y-m-d')
            : Carbon::parse($agendamento->data)->format('Y-m-d');

        $caixaQuery = Caixa::whereDate('data', $dataStr);

        if ($agendamento->barbearia_id) {
            $caixaQuery->where('barbearia_id', $agendamento->barbearia_id);
        } elseif ($this->isTenantContext()) {
            $caixaQuery->where('barbearia_id', $this->tenantId());
        }

        $caixa = $caixaQuery->first();

        if (!$caixa) {
            $caixa = Caixa::create([
                'barbearia_id' => $agendamento->barbearia_id ?? $this->tenantId(),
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
        'origem_id' => $agendamento->id,
        'user_id' => Auth::guard('web')->id(),
    ]);
    }

    /**
     * Lança no Caixa o valor recebido que abate o débito de um plano
     * (origem = vínculo do plano, para aparecer no relatório de planos).
     */
    private function registrarPagamentoPlanoNoCaixa(ClientePlano $cp, float $valor, string $descricao): void
    {
        $valor = round($valor, 2);
        if ($valor <= 0) return;
        $cp->loadMissing(['cliente']);
        $barbeariaId = $cp->barbearia_id ?? $cp->cliente?->barbearia_id ?? $this->tenantId();
        $dataStr = Carbon::now()->format('Y-m-d');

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
            'origem_type' => ClientePlano::class,
            'origem_id' => $cp->id,
            'user_id' => Auth::guard('web')->id(),
        ]);
    }
}
