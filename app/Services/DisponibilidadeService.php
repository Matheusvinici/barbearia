<?php

namespace App\Services;

use App\Models\Agendamento;
use App\Models\Barbeiro;
use App\Models\BloqueioAgenda;
use App\Models\Configuracao;
use Carbon\Carbon;

/**
 * Calcula dias e horários disponíveis de um barbeiro.
 * Usado pela API do bot (Baileys) e pelo webhook oficial (Twilio).
 */
class DisponibilidadeService
{
    public function horarios(int $barbeiroId, string $data): array
    {
        $agendamentos = Agendamento::where('barbeiro_id', $barbeiroId)
            ->whereDate('data', $data)
            ->whereNotIn('status', ['cancelado', 'ausente'])
            ->get(['hora_inicio', 'hora_fim']);

        $bloqueios = BloqueioAgenda::where('barbeiro_id', $barbeiroId)
            ->whereDate('data', $data)
            ->get(['hora_inicio', 'hora_fim']);

        $diaSemana = Carbon::parse($data)->dayOfWeek;
        $barbeiro = Barbeiro::with('horarios')->find($barbeiroId);
        $horariosBarbeiro = $barbeiro?->horarios->where('ativo', true);
        $periodos = $horariosBarbeiro?->where('dia_semana', $diaSemana);

        $faixas = [];
        if ($periodos && $periodos->isNotEmpty()) {
            foreach ($periodos as $p) {
                $faixas[] = ['inicio' => $p->hora_inicio, 'fim' => $p->hora_fim];
            }
        } elseif ($horariosBarbeiro && $horariosBarbeiro->isNotEmpty()) {
            return [];
        } else {
            $faixas[] = [
                'inicio' => Configuracao::get('horario_abertura', '08:00'),
                'fim' => Configuracao::get('horario_fechamento', '18:00'),
            ];
        }

        $intervalo = (int) Configuracao::get('intervalo_minutos', '30');

        $agora = Carbon::now();
        $hoje = $agora->format('Y-m-d');

        $horarios = [];
        foreach ($faixas as $faixa) {
            $inicio = Carbon::parse($data . ' ' . $faixa['inicio']);
            $fim = Carbon::parse($data . ' ' . $faixa['fim']);

            while ($inicio < $fim) {
                if ($data === $hoje && $inicio <= $agora) {
                    $inicio->addMinutes($intervalo);
                    continue;
                }
                $fimSlot = $inicio->copy()->addMinutes($intervalo);
                $disponivel = true;

                foreach ($agendamentos as $ag) {
                    $agInicio = Carbon::parse($data . ' ' . $ag->hora_inicio->format('H:i'));
                    $agFim = Carbon::parse($data . ' ' . $ag->hora_fim->format('H:i'));
                    if ($inicio < $agFim && $fimSlot > $agInicio) {
                        $disponivel = false;
                        break;
                    }
                }

                if ($disponivel) {
                    foreach ($bloqueios as $bl) {
                        $blInicio = Carbon::parse($data . ' ' . $bl->hora_inicio->format('H:i'));
                        $blFim = Carbon::parse($data . ' ' . $bl->hora_fim->format('H:i'));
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

        return $horarios;
    }

    public function diasDisponiveis(int $barbeiroId, int $dias = 30): array
    {
        $diasFuncionamento = Configuracao::get('dias_funcionamento', '1,2,3,4,5,6');
        $diasArray = array_map('intval', explode(',', $diasFuncionamento));

        $lista = [];
        $hoje = Carbon::today();
        Carbon::setLocale('pt_BR');

        for ($i = 0; $i < $dias; $i++) {
            $data = $hoje->copy()->addDays($i);
            if (!in_array($data->dayOfWeek, $diasArray)) {
                continue;
            }
            if (!$this->temHorariosDisponiveis($barbeiroId, $data->format('Y-m-d'))) {
                continue;
            }
            $lista[] = [
                'data' => $data->format('Y-m-d'),
                'label' => $data->translatedFormat('l, j \d\e F'),
            ];
        }

        return $lista;
    }

    public function temHorariosDisponiveis(int $barbeiroId, string $data): bool
    {
        $agendamentos = Agendamento::where('barbeiro_id', $barbeiroId)
            ->whereDate('data', $data)
            ->whereNotIn('status', ['cancelado', 'ausente'])
            ->count();

        $bloqueios = BloqueioAgenda::where('barbeiro_id', $barbeiroId)
            ->whereDate('data', $data)
            ->count();

        $diaSemana = Carbon::parse($data)->dayOfWeek;
        $barbeiro = Barbeiro::with('horarios')->find($barbeiroId);
        $horariosBarbeiro = $barbeiro?->horarios->where('ativo', true);
        $periodos = $horariosBarbeiro?->where('dia_semana', $diaSemana);

        $faixas = [];
        if ($periodos && $periodos->isNotEmpty()) {
            foreach ($periodos as $p) {
                $faixas[] = ['inicio' => $p->hora_inicio, 'fim' => $p->hora_fim];
            }
        } elseif ($horariosBarbeiro && $horariosBarbeiro->isNotEmpty()) {
            return false;
        } else {
            $faixas[] = [
                'inicio' => Configuracao::get('horario_abertura', '08:00'),
                'fim' => Configuracao::get('horario_fechamento', '18:00'),
            ];
        }

        $intervalo = (int) Configuracao::get('intervalo_minutos', '30');

        $totalSlots = 0;
        foreach ($faixas as $faixa) {
            $inicio = Carbon::parse($data . ' ' . $faixa['inicio']);
            $fim = Carbon::parse($data . ' ' . $faixa['fim']);
            while ($inicio < $fim) {
                $totalSlots++;
                $inicio->addMinutes($intervalo);
            }
        }

        return ($agendamentos + $bloqueios) < $totalSlots;
    }
}
