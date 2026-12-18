<?php

namespace App\Http\Controllers\Bot;

use App\Http\Controllers\Controller;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Servico;
use App\Models\Cliente;
use App\Models\Agendamento;
use App\Models\Configuracao;
use App\Services\AgendamentoBotService;
use App\Services\DisponibilidadeService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Notifications\LembreteAgendamento;

class WebhookController extends Controller
{
    public function barbeiros()
    {
        $barbeiros = Barbeiro::where('ativo', true)->get(['id', 'nome']);
        return response()->json($barbeiros);
    }

    public function servicos(Request $request)
    {
        $query = Servico::where('ativo', true);
        if ($request->has('barbearia_id')) {
            $barbearia = Barbearia::find($request->barbearia_id);
            if ($barbearia) {
                $ids = collect([$barbearia->id])->merge($barbearia->filiais->pluck('id'));
                $query->whereIn('barbearia_id', $ids);
            } else {
                $query->where('barbearia_id', $request->barbearia_id);
            }
        }
        $servicos = $query->get(['id', 'nome', 'preco', 'duracao_minutos']);
        return response()->json($servicos);
    }

    public function horarios(Request $request, DisponibilidadeService $disponibilidade)
    {
        $request->validate([
            'barbeiro_id' => 'required|exists:barbeiros,id',
            'data' => 'required|date_format:Y-m-d',
        ]);

        return response()->json($disponibilidade->horarios((int) $request->barbeiro_id, $request->data));
    }

    public function diasDisponiveis(Request $request, DisponibilidadeService $disponibilidade)
    {
        $request->validate([
            'barbeiro_id' => 'required|exists:barbeiros,id',
        ]);

        return response()->json($disponibilidade->diasDisponiveis((int) $request->barbeiro_id));
    }

    public function agendar(Request $request, AgendamentoBotService $botService)
    {
        $request->validate([
            'barbeiro_id' => 'required|exists:barbeiros,id',
            'servico_id' => 'required|exists:servicos,id',
            'data' => 'required|date_format:Y-m-d',
            'hora' => 'required|date_format:H:i',
            'cliente_nome' => 'required|string|max:255',
            'cliente_telefone' => 'required|string|max:20',
        ]);

        $agendamento = $botService->criar($request->only([
            'barbeiro_id', 'servico_id', 'data', 'hora',
            'cliente_nome', 'cliente_telefone', 'whatsapp_id',
        ]));

        return response()->json([
            'success' => true,
            'agendamento_id' => $agendamento->id,
            'message' => 'Agendamento confirmado!',
            'data' => $request->data,
            'hora' => $request->hora,
            'barbeiro' => $agendamento->barbeiro->nome,
            'servico' => $agendamento->servicos->first()->nome,
            'preco' => $agendamento->servicos->first()->pivot->preco_praticado,
        ]);
    }

    public function lembretes(Request $request)
    {
        $agora = Carbon::now();
        $hoje = $agora->format('Y-m-d');
        $horaAtual = $agora->format('H:i:s');

        $agendamentos = Agendamento::whereDate('data', $hoje)
            ->whereIn('status', ['pendente', 'confirmado'])
            ->with('cliente', 'barbeiro', 'servicos')
            ->get();

        $result = [];

        foreach ($agendamentos as $ag) {
            $horaInicio = $ag->hora_inicio instanceof Carbon
                ? $ag->hora_inicio->format('H:i')
                : $ag->hora_inicio;

            $horaInicioCarbon = Carbon::parse($hoje . ' ' . $horaInicio);
            $diffMinutos = $agora->diffInMinutes($horaInicioCarbon, false);

            if ($diffMinutos < 0) continue;

            $entry = [
                'id' => $ag->id,
                'cliente_nome' => $ag->cliente->nome,
                'cliente_telefone' => $ag->cliente->telefone,
                'barbeiro_nome' => $ag->barbeiro->nome,
                'data' => $ag->data->format('Y-m-d'),
                'hora' => $horaInicio,
                'servicos' => $ag->servicos->pluck('nome')->implode(', '),
            ];

            if ($diffMinutos <= 65 && $diffMinutos >= 55 && !$ag->lembrete_1h_at) {
                $entry['tipo'] = '1h';
                $result[] = $entry;
            } elseif ($diffMinutos <= 35 && $diffMinutos >= 25 && !$ag->lembrete_30min_at) {
                $entry['tipo'] = '30min';
                $result[] = $entry;
            } elseif ($diffMinutos <= 20 && $diffMinutos >= 10 && !$ag->lembrete_15min_at) {
                $entry['tipo'] = '15min';
                $result[] = $entry;
            }
        }

        return response()->json($result);
    }

    public function novosAgendamentos()
    {
        $agora = Carbon::now();
        $poucosMinutosAtras = $agora->copy()->subMinutes(5);

        $agendamentos = Agendamento::where('created_at', '>=', $poucosMinutosAtras)
            ->whereNull('barber_notified_at')
            ->with(['cliente', 'barbeiro', 'servicos'])
            ->get();

        return response()->json($agendamentos->map(function ($ag) {
            return [
                'id' => $ag->id,
                'cliente_nome' => $ag->cliente->nome,
                'barbeiro_nome' => $ag->barbeiro->nome,
                'barbeiro_telefone' => $ag->barbeiro->telefone,
                'data' => $ag->data->format('Y-m-d'),
                'hora' => $ag->hora_inicio instanceof Carbon
                    ? $ag->hora_inicio->format('H:i')
                    : $ag->hora_inicio,
                'servicos' => $ag->servicos->pluck('nome')->implode(', '),
                'origem' => $ag->origem,
            ];
        }));
    }

    public function marcarNotificadoBarbeiro(Request $request)
    {
        $request->validate(['agendamento_id' => 'required|exists:agendamentos,id']);

        Agendamento::where('id', $request->agendamento_id)
            ->whereNull('barber_notified_at')
            ->update(['barber_notified_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function marcarLembreteEnviado(Request $request)
    {
        $request->validate([
            'agendamento_id' => 'required|exists:agendamentos,id',
            'tipo' => 'required|in:1h,30min,15min',
        ]);

        $coluna = match ($request->tipo) {
            '1h' => 'lembrete_1h_at',
            '30min' => 'lembrete_30min_at',
            '15min' => 'lembrete_15min_at',
        };

        Agendamento::where('id', $request->agendamento_id)
            ->whereNull($coluna)
            ->update([$coluna => now()]);

        return response()->json(['success' => true]);
    }

    public function verificarCliente($whatsappId)
    {
        $cliente = Cliente::where('whatsapp_id', $whatsappId)
            ->orWhere('telefone', $whatsappId)
            ->first(['nome']);

        if ($cliente && $cliente->nome !== 'Cliente WhatsApp') {
            return response()->json(['exists' => true, 'nome' => $cliente->nome]);
        }

        return response()->json(['exists' => false]);
    }

}
