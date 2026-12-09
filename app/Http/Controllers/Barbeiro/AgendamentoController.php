<?php

namespace App\Http\Controllers\Barbeiro;

use App\Http\Controllers\Controller;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Caixa;
use App\Models\CaixaMovimentacao;
use App\Models\ClientePlano;
use App\Models\ClientePlanoUso;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AgendamentoController extends Controller
{
    public function index()
    {
        $barbeiro = Auth::guard('barbeiro')->user();

        $query = Agendamento::with('cliente', 'servicos', 'barbearia');

        if ($barbeiro->hasRole('proprietario')) {
            $barbearias = Barbearia::whereHas('barbeiros', function ($q) use ($barbeiro) {
                $q->where('barbeiros.id', $barbeiro->id);
            })->orWhereIn('id', function ($q) use ($barbeiro) {
                $q->select('parent_id')->from('barbearias')
                  ->whereIn('id', function ($q2) use ($barbeiro) {
                      $q2->select('barbearia_id')->from('barbeiros')->where('id', $barbeiro->id);
                  });
            })->pluck('id');

            $query->whereIn('barbearia_id', $barbearias);
        } else {
            $query->where('barbeiro_id', $barbeiro->id);
        }

        $agendamentos = $query->whereDate('data', '>=', Carbon::today()->subDay())
            ->orderBy('data')
            ->orderBy('hora_inicio')
            ->paginate(20);

        return view('barbeiro.agendamentos.index', compact('agendamentos'));
    }

    public function confirmar(Request $request, ?Barbearia $barbearia = null, ?Agendamento $agendamento = null)
    {
        abort_if(!$agendamento, 404);
        $barbeiro = Auth::guard('barbeiro')->user();

        if (!$barbeiro->hasRole('proprietario') && $agendamento->barbeiro_id !== $barbeiro->id) {
            return redirect()->back()->with('error', 'Este agendamento não pertence a você.');
        }

        if ($agendamento->status !== 'pendente') {
            return redirect()->back()->with('error', 'Agendamento não está pendente.');
        }

        $agendamento->update(['status' => 'confirmado']);

        return redirect()->back()->with('success', 'Presença confirmada!');
    }

    public function realizar(Request $request, ?Barbearia $barbearia = null, ?Agendamento $agendamento = null)
    {
        abort_if(!$agendamento, 404);
        $barbeiro = Auth::guard('barbeiro')->user();

        if (!$barbeiro->hasRole('proprietario') && $agendamento->barbeiro_id !== $barbeiro->id) {
            return redirect()->back()->with('error', 'Este agendamento não pertence a você.');
        }

        if (!in_array($agendamento->status, ['confirmado', 'pendente'])) {
            return redirect()->back()->with('error', 'Agendamento não pode ser marcado como realizado.');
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
            ClientePlanoUso::where('agendamento_id', $agendamento->id)->delete();
            $mov = CaixaMovimentacao::where('origem_type', Agendamento::class)->where('origem_id', $agendamento->id)->first();
            if ($mov) {
                $caixa = $mov->caixa;
                if ($caixa && !$caixa->fechado) {
                    $caixa->decrement('total_entradas', (float) $mov->valor);
                    $caixa->saldo_final = $caixa->saldo_inicial + $caixa->total_entradas - $caixa->total_saidas;
                    $caixa->save();
                }
                $mov->delete();
            }
            return redirect()->back()->with('success', 'Serviço realizado como Bonificado (sem lançamento no financeiro).');
        }
        $usarPlano = $request->boolean('usar_plano', $agendamento->usar_plano);
        if (($data['forma_pagamento'] ?? null) === 'Plano') $usarPlano = true;
        $querDesconto = $request->boolean('desconto');
        $valorDescontoReq = max(0, (float) ($data['valor_desconto'] ?? 0));
        $totalOriginal = (float) $agendamento->total;
        $clientePlanoId = $data['cliente_plano_id'] ?? $agendamento->cliente_plano_id;
        if ($usarPlano && !$clientePlanoId) $clientePlanoId = $agendamento->plano_info?->id;

        $agendamento->update([
            'status' => 'realizado',
            'forma_pagamento' => $data['forma_pagamento'],
            'bonificado' => false,
            'usar_plano' => $usarPlano,
            'cliente_plano_id' => $usarPlano ? $clientePlanoId : $agendamento->cliente_plano_id,
        ]);

        $ag = $agendamento->fresh()->load(['servicos', 'cliente', 'clientePlano.plano', 'clientePlano.usos']);
        $descontoAplicado = false;
        $valorDescontoFinal = 0.0;
        if ($usarPlano) {
            $resumo = $ag->resumo_plano;
            if ($resumo['tem_plano'] && !$resumo['expirado'] && $resumo['pago']) {
                if ($resumo['dentro']) {
                    // sem cobrança (desconto irrelevante)
                } else {
                    $valorExcedente = (float) $resumo['valor_excedente'];
                    if ($valorExcedente > 0) {
                        $valorDescontoFinal = $querDesconto ? min($valorDescontoReq, $valorExcedente) : 0;
                        $descontoAplicado = $valorDescontoFinal > 0;
                        $valorCobrar = max(0, $valorExcedente - $valorDescontoFinal);
                        $desc = "Serviço realizado (excedente plano {$resumo['plano_nome']}) - {$ag->cliente->nome}";
                        if ($descontoAplicado) $desc .= " (desconto R$ " . number_format($valorDescontoFinal, 2, ',', '.') . ")";
                        if ($valorCobrar > 0) {
                            $this->registrarNoCaixa($ag, $valorCobrar, $desc);
                        }
                        $ag->update(['total_original' => $totalOriginal, 'desconto' => $descontoAplicado, 'valor_desconto' => $valorDescontoFinal]);
                        $ag = $ag->fresh()->load(['servicos', 'cliente']);
                    }
                }
            } else {
                $valorDescontoFinal = $querDesconto ? min($valorDescontoReq, $totalOriginal) : 0;
                $descontoAplicado = $valorDescontoFinal > 0;
                $valorCobrar = max(0, $totalOriginal - $valorDescontoFinal);
                $ag->update(['total_original' => $totalOriginal, 'total' => $valorCobrar, 'desconto' => $descontoAplicado, 'valor_desconto' => $valorDescontoFinal]);
                $ag = $ag->fresh()->load(['servicos', 'cliente']);
                $this->registrarNoCaixa($ag, null, $this->descricaoComDesconto($ag));
            }
        } else {
            $valorDescontoFinal = $querDesconto ? min($valorDescontoReq, $totalOriginal) : 0;
            $descontoAplicado = $valorDescontoFinal > 0;
            $valorCobrar = max(0, $totalOriginal - $valorDescontoFinal);
            $ag->update(['total_original' => $totalOriginal, 'total' => $valorCobrar, 'desconto' => $descontoAplicado, 'valor_desconto' => $valorDescontoFinal]);
            $ag = $ag->fresh()->load(['servicos', 'cliente']);
            $this->registrarNoCaixa($ag, null, $this->descricaoComDesconto($ag));
        }
        if ($usarPlano) $this->registrarUsoPlano($ag);

        // Valor recebido na sessão abate o débito do plano e entra no Caixa
        $msgAbate = '';
        $valorAbateReq = max(0, (float) ($data['valor_abate'] ?? 0));
        if ($usarPlano && $valorAbateReq > 0.009 && $ag->clientePlano) {
            $vinc = $ag->clientePlano->fresh()->load(['cliente', 'plano']);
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
                $this->registrarPagamentoPlanoNoCaixa($vinc, $abate, "Plano {$vinc->plano->nome} - {$vinc->cliente->nome} (recebido na sessão " . now()->format('d/m/Y') . ')');
                $faltaDepois = max(0, $contratado - (float) $vinc->valor_pago);
                $msgAbate = ' Abatido R$ ' . number_format($abate, 2, ',', '.') . ' do plano' . ($faltaDepois > 0.009 ? ' (restam R$ ' . number_format($faltaDepois, 2, ',', '.') . ').' : ' (plano quitado!).');
            }
        }

        $msg = 'Serviço marcado como realizado!';
        $agMsg = $ag->fresh();
        if ($usarPlano && isset($resumo) && $resumo['tem_plano'] && !$resumo['expirado'] && $resumo['pago']) {
            if ($resumo['dentro']) $msg = 'Serviço realizado com plano (sem cobrança, dentro da cota).';
            elseif ($resumo['valor_excedente'] > 0) {
                $final = max(0, (float) $resumo['valor_excedente'] - (float) ($agMsg->valor_desconto ?? 0));
                $msg = 'Serviço realizado! Excedente de R$ ' . number_format($final, 2, ',', '.') . ' lançado no caixa.';
            }
        } elseif ($agMsg->desconto) {
            $msg = 'Serviço realizado com desconto! Valor final R$ ' . number_format((float) $agMsg->total, 2, ',', '.') . ' lançado no caixa.';
        }
        return redirect()->back()->with('success', $msg . $msgAbate);
    }

    public function cancelar(Request $request, ?Barbearia $barbearia = null, ?Agendamento $agendamento = null)
    {
        abort_if(!$agendamento, 404);
        $barbeiro = Auth::guard('barbeiro')->user();

        if (!$barbeiro->hasRole('proprietario') && $agendamento->barbeiro_id !== $barbeiro->id) {
            return redirect()->back()->with('error', 'Este agendamento não pertence a você.');
        }

        $agendamento->update(['status' => 'cancelado']);

        return redirect()->back()->with('success', 'Agendamento cancelado.');
    }

    private function descricaoComDesconto(Agendamento $ag): string
    {
        $base = "Serviço realizado por {$ag->barbeiro->nome} - {$ag->cliente->nome}";
        if ($ag->desconto && (float) $ag->valor_desconto > 0) {
            $base .= " (desconto R$ " . number_format((float) $ag->valor_desconto, 2, ',', '.') . ")";
        }
        return $base;
    }

    private function registrarUsoPlano(Agendamento $ag)
    {
        if ((bool) ($ag->bonificado ?? false)) return;
        $ag->load(['cliente.planos.plano.quotas', 'cliente.planos.usos', 'servicos', 'clientePlano.plano.quotas', 'clientePlano.usos']);
        $cp = $ag->clientePlano ?? $ag->cliente?->planos?->where('ativo', true)->first();
        if (!$cp) return;
        if (!$cp->pago || $cp->expirado || !$cp->ativo) return;
        if (ClientePlanoUso::where('agendamento_id', $ag->id)->exists()) return;
        foreach ($ag->servicos as $servico) {
            if (!$cp->isServicoDentroDaCota($servico->id)) continue;
            ClientePlanoUso::create([
                'cliente_plano_id' => $cp->id,
                'agendamento_id' => $ag->id,
                'servico_id' => $servico->id,
                'usado_em' => now(),
            ]);
            $cp->load('usos');
        }
    }

    private function registrarNoCaixa(Agendamento $agendamento, ?float $valorOverride = null, ?string $descricaoOverride = null)
    {
        if ((bool) ($agendamento->bonificado ?? false)) return;
        $valor = $valorOverride ?? (float) $agendamento->total;
        if ($valor <= 0) return;
        $descricao = $descricaoOverride ?? "Serviço realizado por {$agendamento->barbeiro->nome} - {$agendamento->cliente->nome}";
        $dataStr = Carbon::parse($agendamento->data)->format('Y-m-d');

        $caixa = Caixa::whereDate('data', $dataStr);
        if ($agendamento->barbearia_id) {
            $caixa->where('barbearia_id', $agendamento->barbearia_id);
        }
        $caixa = $caixa->first();

        if (!$caixa) {
            $caixa = Caixa::create([
                'barbearia_id' => $agendamento->barbearia_id,
                'data' => $dataStr,
                'saldo_inicial' => 0,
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
        ]);
    }

    private function registrarPagamentoPlanoNoCaixa(ClientePlano $cp, float $valor, string $descricao): void
    {
        $valor = round($valor, 2);
        if ($valor <= 0) return;
        $cp->loadMissing(['cliente']);
        $dataStr = Carbon::now()->format('Y-m-d');

        $caixa = Caixa::whereDate('data', $dataStr);
        if ($cp->barbearia_id) {
            $caixa->where('barbearia_id', $cp->barbearia_id);
        }
        $caixa = $caixa->first();

        if (!$caixa) {
            $caixa = Caixa::create([
                'barbearia_id' => $cp->barbearia_id,
                'data' => $dataStr,
                'saldo_inicial' => 0,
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
        ]);
    }
}
