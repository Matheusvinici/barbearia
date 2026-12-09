<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TenantScoped;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\CaixaMovimentacao;
use App\Models\ClientePlano;
use App\Models\Despesa;
use App\Models\Servico;
use App\Models\Venda;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;

class RelatorioController extends Controller
{
    use TenantScoped;

    public function index(Request $request)
    {
        $mes = (int) $request->get('mes', Carbon::now()->month);
        $ano = (int) $request->get('ano', Carbon::now()->year);
        $tipo = $request->get('tipo', '');
        $barbeariaId = $request->get('barbearia_id');

        $dataInicio = Carbon::create($ano, $mes, 1)->startOfDay();
        $dataFim = Carbon::create($ano, $mes, 1)->endOfMonth()->endOfDay();

        $query = CaixaMovimentacao::with('origem')->whereBetween('created_at', [$dataInicio, $dataFim]);

        if ($this->isTenantContext()) {
            $query = $this->applyTenantScope($query);
        } elseif ($barbeariaId) {
            $query->where('barbearia_id', $barbeariaId);
        }

        if (in_array($tipo, ['entrada', 'saida'])) {
            $query->where('tipo', $tipo);
        }

        $movimentacoes = $query->orderByDesc('created_at')->get();

        $entradas = $movimentacoes->where('tipo', 'entrada');
        $saidas = $movimentacoes->where('tipo', 'saida');

        $totalEntradas = round($entradas->sum('valor'), 2);
        $totalSaidas = round($saidas->sum('valor'), 2);
        $saldo = round($totalEntradas - $totalSaidas, 2);

        $totalAtendimentos = $entradas->where('origem_type', Agendamento::class)->count();
        $totalVendas = $entradas->where('origem_type', Venda::class)->count();
        $ticketMedio = $totalAtendimentos > 0 ? round($totalEntradas / $totalAtendimentos, 2) : 0;

        $porBarbeiro = $entradas
            ->filter(fn ($m) => $m->origem_type === Agendamento::class && $m->origem?->barbeiro)
            ->groupBy(fn ($m) => $m->origem->barbeiro->nome)
            ->map(fn ($items) => [
                'quantidade' => $items->count(),
                'total' => round($items->sum('valor'), 2),
            ])
            ->sortByDesc('total');

        $porCategoriaSaida = $saidas
            ->filter(fn ($m) => $m->origem_type === Despesa::class && $m->origem?->categoria)
            ->groupBy(fn ($m) => $m->origem->categoria)
            ->map(fn ($items) => round($items->sum('valor'), 2))
            ->sortByDesc(fn ($v) => $v);

        $porDia = $movimentacoes
            ->groupBy(fn ($m) => (int) $m->created_at->format('d'))
            ->map(fn ($items) => [
                'entradas' => round($items->where('tipo', 'entrada')->sum('valor'), 2),
                'saidas' => round($items->where('tipo', 'saida')->sum('valor'), 2),
            ]);

        $barbearias = Barbearia::orderBy('nome')->get();
        $mesesList = range(1, 12);
        $anosList = range(Carbon::now()->year - 3, Carbon::now()->year + 1);

        return view('admin.relatorios.index', compact(
            'mes', 'ano', 'tipo', 'barbeariaId',
            'movimentacoes', 'entradas', 'saidas',
            'totalEntradas', 'totalSaidas', 'saldo',
            'totalAtendimentos', 'totalVendas', 'ticketMedio',
            'porBarbeiro', 'porCategoriaSaida', 'porDia',
            'barbearias', 'mesesList', 'anosList',
            'dataInicio', 'dataFim'
        ));
    }

    public function faturamento(Request $request)
    {
        return redirect()->route(
            $this->isTenantContext()
                ? 'tenant.admin.relatorios.index'
                : 'admin.relatorios.index',
            array_merge(
                $this->isTenantContext() ? [$this->getTenant()->slug] : [],
                $request->query()
            )
        );
    }

    /**
     * Relatório de Planos: pendentes de pagamento, pagos, ativos, vencidos
     * + previsão a receber dos planos ativos e recebido por mês (caixa).
     */
    public function planos(Request $request)
    {
        $situacao = $request->get('situacao', 'pendentes');
        if (!in_array($situacao, ['todos', 'pendentes', 'pagos', 'ativos', 'vencidos'])) {
            $situacao = 'pendentes';
        }
        $busca = trim((string) $request->get('busca', ''));
        $vencDe = $request->get('venc_de', '');
        $vencAte = $request->get('venc_ate', '');

        $base = ClientePlano::with(['cliente', 'plano.quotas.servico', 'usos'])
            ->leftJoin('planos', 'planos.id', '=', 'cliente_plano.plano_id')
            ->leftJoin('clientes', 'clientes.id', '=', 'cliente_plano.cliente_id')
            ->select('cliente_plano.*')
            ->selectRaw('COALESCE(cliente_plano.valor_total, planos.valor, 0) as plano_valor_calc')
            ->selectRaw('GREATEST(COALESCE(cliente_plano.valor_total, planos.valor, 0) - COALESCE(cliente_plano.valor_pago, 0), 0) as pendente_calc');

        if ($this->isTenantContext()) {
            $base->whereIn('cliente_plano.barbearia_id', $this->tenantIds());
        }

        if ($busca !== '') {
            $base->where(function ($q) use ($busca) {
                $q->where('clientes.nome', 'like', "%{$busca}%")
                    ->orWhere('clientes.telefone', 'like', "%{$busca}%")
                    ->orWhere('clientes.cpf', 'like', "%{$busca}%");
            });
        }
        if ($vencDe !== '') {
            $base->whereRaw('COALESCE(cliente_plano.vencimento, cliente_plano.data_fim) >= ?', [$vencDe]);
        }
        if ($vencAte !== '') {
            $base->whereRaw('COALESCE(cliente_plano.vencimento, cliente_plano.data_fim) <= ?', [$vencAte]);
        }

        if ($situacao === 'pendentes') {
            $base->having('pendente_calc', '>', 0.009);
        } elseif ($situacao === 'pagos') {
            $base->having('pendente_calc', '<=', 0.009);
        } elseif ($situacao === 'vencidos') {
            $base->whereRaw("COALESCE(cliente_plano.vencimento, cliente_plano.data_fim) IS NOT NULL AND COALESCE(cliente_plano.vencimento, cliente_plano.data_fim) < ?", [now()->format('Y-m-d')]);
        } elseif ($situacao === 'ativos') {
            $base->where('cliente_plano.ativo', true);
        }

        $todos = $base->orderByRaw('CASE WHEN pendente_calc > 0 THEN 0 ELSE 1 END')
            ->orderBy('cliente_plano.id', 'desc')
            ->get();

        $totalContratado = (float) $todos->sum('plano_valor_calc');
        $totalRecebido = (float) $todos->sum('valor_pago');
        $totalAReceber = (float) $todos->sum('pendente_calc');
        $qtd = $todos->count();
        $qtdQuitados = $todos->where('pendente_calc', '<=', 0.009)->count();
        $percQuitado = $qtd > 0 ? round($qtdQuitados / $qtd * 100, 1) : 0;

        // Previsão: soma do que falta receber dos planos ATIVOS (independe do filtro de situação)
        $prevQuery = ClientePlano::with(['cliente'])
            ->leftJoin('planos', 'planos.id', '=', 'cliente_plano.plano_id')
            ->select('cliente_plano.*')
            ->selectRaw('COALESCE(cliente_plano.valor_total, planos.valor, 0) as plano_valor_calc')
            ->selectRaw('GREATEST(COALESCE(cliente_plano.valor_total, planos.valor, 0) - COALESCE(cliente_plano.valor_pago, 0), 0) as pendente_calc')
            ->where('cliente_plano.ativo', true);
        if ($this->isTenantContext()) {
            $prevQuery->whereIn('cliente_plano.barbearia_id', $this->tenantIds());
        }
        $prevTodos = $prevQuery->get();
        $prevPend = $prevTodos->where('pendente_calc', '>', 0.009);
        $previsaoAtivos = (float) $prevPend->sum('pendente_calc');
        $qtdAtivosPendente = (int) $prevPend->count();

        // Gráfico: recebido de planos por mês (últimos 6 meses, pelo caixa)
        $movQ = CaixaMovimentacao::where('tipo', 'entrada')
            ->where('origem_type', ClientePlano::class)
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth());
        if ($this->isTenantContext()) {
            $movQ = $this->applyTenantScope($movQ);
        }
        $porMes = $movQ->get()->groupBy(fn ($m) => $m->created_at->format('Y-m'))->map(fn ($g) => round($g->sum('valor'), 2));
        $mesesGraf = [];
        for ($i = 5; $i >= 0; $i--) {
            $k = now()->subMonths($i)->format('Y-m');
            $mesesGraf[] = ['mes' => Carbon::createFromFormat('Y-m', $k)->translatedFormat('M/y'), 'total' => (float) ($porMes[$k] ?? 0)];
        }

        // Paginação manual
        $porPagina = 15;
        $pagina = max(1, (int) $request->get('page', 1));
        $planos = new \Illuminate\Pagination\LengthAwarePaginator(
            $todos->forPage($pagina, $porPagina)->values(),
            $todos->count(),
            $porPagina,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.relatorios.planos', compact(
            'situacao', 'busca', 'vencDe', 'vencAte', 'planos',
            'totalContratado', 'totalRecebido', 'totalAReceber',
            'qtd', 'qtdQuitados', 'percQuitado',
            'previsaoAtivos', 'qtdAtivosPendente', 'mesesGraf'
        ));
    }

    /**
     * Previsão do mês: orçamento se todos os agendados forem realizados.
     * Taxas de realização e cancelamento sobre os concluídos.
     */
    public function previsao(Request $request)
    {
        $mes = (int) $request->get('mes', Carbon::now()->month);
        $ano = (int) $request->get('ano', Carbon::now()->year);
        $barbeiroId = $request->get('barbeiro_id');
        $barbeariaId = $request->get('barbearia_id');

        $inicio = Carbon::create($ano, $mes, 1)->startOfMonth()->format('Y-m-d');
        $fim = Carbon::create($ano, $mes, 1)->endOfMonth()->format('Y-m-d');

        $q = Agendamento::whereDate('data', '>=', $inicio)->whereDate('data', '<=', $fim);
        if ($this->isTenantContext()) {
            $q = $this->applyTenantScope($q);
        } elseif ($barbeariaId) {
            $q->where('barbearia_id', $barbeariaId);
        }
        if ($barbeiroId) {
            $q->where('barbeiro_id', $barbeiroId);
        }
        $ags = $q->get();

        $realizados = $ags->where('status', 'realizado');
        $agendados = $ags->whereIn('status', ['pendente', 'confirmado']);
        $cancelados = $ags->where('status', 'cancelado');
        $ausentes = $ags->where('status', 'ausente');

        $valRealizado = (float) $realizados->sum('total');
        $valPrevisto = (float) $agendados->sum('total');
        $valPerdido = (float) ($cancelados->sum('total') + $ausentes->sum('total'));
        $previsaoTotal = $valRealizado + $valPrevisto;

        $nReal = $realizados->count();
        $nAg = $agendados->count();
        $nCanc = $cancelados->count() + $ausentes->count();
        $concluidos = $nReal + $nCanc;
        $taxaRealizacao = $concluidos > 0 ? round($nReal / $concluidos * 100, 1) : null;
        $taxaCancelamento = $concluidos > 0 ? round($nCanc / $concluidos * 100, 1) : null;

        // Por dia: agendados x realizados x cancelados (qtd e R$)
        $porDia = [];
        $cursor = Carbon::create($ano, $mes, 1)->startOfMonth();
        $ultimo = Carbon::create($ano, $mes, 1)->endOfMonth();
        while ($cursor->lte($ultimo)) {
            $d = $cursor->format('Y-m-d');
            $doDia = $ags->filter(fn ($a) => ($a->data instanceof Carbon ? $a->data->format('Y-m-d') : substr((string) $a->data, 0, 10)) === $d);
            $porDia[] = [
                'data' => $d,
                'data_br' => $cursor->format('d/m'),
                'qtd_ag' => $doDia->whereIn('status', ['pendente', 'confirmado'])->count(),
                'qtd_real' => $doDia->where('status', 'realizado')->count(),
                'qtd_canc' => $doDia->whereIn('status', ['cancelado', 'ausente'])->count(),
                'val_prev' => round($doDia->whereIn('status', ['pendente', 'confirmado'])->sum('total'), 2),
                'val_real' => round($doDia->where('status', 'realizado')->sum('total'), 2),
            ];
            $cursor->addDay();
        }

        $barbeirosQ = Barbeiro::where('ativo', true);
        $barbeariasQ = Barbearia::orderBy('nome');
        if ($this->isTenantContext()) {
            $ids = $this->tenantIds();
            $barbeirosQ->whereIn('barbearia_id', $ids);
            $barbeariasQ->whereIn('id', $ids);
        }
        $barbeiros = $barbeirosQ->orderBy('nome')->get();
        $barbearias = $barbeariasQ->get();
        $mesesList = range(1, 12);
        $anosList = range(Carbon::now()->year - 2, Carbon::now()->year + 1);

        return view('admin.relatorios.previsao', compact(
            'mes', 'ano', 'barbeiroId', 'barbeariaId', 'barbeiros', 'barbearias', 'mesesList', 'anosList',
            'nReal', 'nAg', 'nCanc', 'valRealizado', 'valPrevisto', 'valPerdido', 'previsaoTotal',
            'taxaRealizacao', 'taxaCancelamento', 'porDia'
        ));
    }

    public function servicos(Request $request)
    {
        $dataInicio = $request->get('data_inicio', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $dataFim = $request->get('data_fim', Carbon::now()->format('Y-m-d'));

        $servicos = Servico::withCount(['agendamentos' => function ($q) use ($dataInicio, $dataFim) {
            $q->where('status', 'realizado')
              ->where(function ($qq) {
                  $qq->where('bonificado', false)->orWhereNull('bonificado');
              })
              ->whereDate('data', '>=', $dataInicio)
              ->whereDate('data', '<=', $dataFim);
        }]);

        if ($this->isTenantContext()) {
            $servicos = $this->applyTenantScope($servicos);
        }

        $servicos = $servicos->get();

        $servicosData = $servicos->map(function ($s) {
            $qtd = (int) $s->agendamentos_count;
            return [
                'nome' => $s->nome,
                'quantidade' => $qtd,
                'receita' => $qtd * $s->preco,
                'preco_medio' => $s->preco,
                'duracao_media' => $s->duracao_minutos,
            ];
        });

        $receitaTotal = $servicosData->sum('receita');

        return view('admin.relatorios.servicos', compact('dataInicio', 'dataFim', 'servicos', 'servicosData', 'receitaTotal'));
    }

    public function pdfFaturamento(Request $request)
    {
        $mes = (int) $request->get('mes', Carbon::now()->month);
        $ano = (int) $request->get('ano', Carbon::now()->year);
        $tipo = $request->get('tipo', '');
        $barbeariaId = $request->get('barbearia_id');

        $dataInicio = Carbon::create($ano, $mes, 1)->startOfDay();
        $dataFim = Carbon::create($ano, $mes, 1)->endOfMonth()->endOfDay();

        $query = CaixaMovimentacao::with('origem')->whereBetween('created_at', [$dataInicio, $dataFim]);

        if ($this->isTenantContext()) {
            $query = $this->applyTenantScope($query);
        } elseif ($barbeariaId) {
            $query->where('barbearia_id', $barbeariaId);
        }

        if (in_array($tipo, ['entrada', 'saida'])) {
            $query->where('tipo', $tipo);
        }

        $movimentacoes = $query->orderBy('created_at')->get();

        $totalEntradas = round($movimentacoes->where('tipo', 'entrada')->sum('valor'), 2);
        $totalSaidas = round($movimentacoes->where('tipo', 'saida')->sum('valor'), 2);
        $saldo = round($totalEntradas - $totalSaidas, 2);

        $nomeMes = Carbon::create($ano, $mes, 1)->translatedFormat('F \d\e Y');

        $pdf = Pdf::loadView('admin.relatorios.pdf-faturamento', compact(
            'movimentacoes', 'totalEntradas', 'totalSaidas', 'saldo',
            'mes', 'ano', 'nomeMes', 'tipo'
        ));

        return $pdf->download("relatorio-financeiro-{$ano}-{$mes}.pdf");
    }
}