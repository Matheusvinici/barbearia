<?php

namespace App\Services;

use App\Livewire\Admin\BuscarCliente;
use App\Models\Agendamento;
use App\Models\Barbeiro;
use App\Models\Cliente;
use App\Models\Servico;
use App\Models\User;
use App\Notifications\NovoAgendamentoBot;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Cria agendamentos vindos do WhatsApp (Baileys ou Twilio oficial).
 * O agendamento cai no perfil de agendamentos com origem 'bot'.
 */
class AgendamentoBotService
{
    public function criar(array $dados): Agendamento
    {
        $servico = Servico::findOrFail($dados['servico_id']);
        $horaInicio = Carbon::parse($dados['data'] . ' ' . $dados['hora']);
        $horaFim = $horaInicio->copy()->addMinutes((int) $servico->duracao_minutos);

        // Unidade do serviço/barbeiro: cliente online precisa nascer nela,
        // senão fica com barbearia_id NULL e some da lista de clientes.
        $barbeariaId = $servico->barbearia_id
            ?? Barbeiro::find($dados['barbeiro_id'])?->barbearia_id;

        $variants = BuscarCliente::phoneVariants($dados['cliente_telefone']);
        $cliente = Cliente::whereIn('telefone', $variants)
                ->when($barbeariaId, fn ($q) => $q->where('barbearia_id', $barbeariaId))
                ->first()
            ?? Cliente::whereIn('telefone', $variants)->first()
            ?? Cliente::create([
                'nome' => $dados['cliente_nome'],
                'telefone' => BuscarCliente::phoneKey($dados['cliente_telefone']) ?: $dados['cliente_telefone'],
                'whatsapp_id' => $dados['whatsapp_id'] ?? null,
                'barbearia_id' => $barbeariaId,
            ]);

        if (!$cliente->barbearia_id && $barbeariaId) {
            $cliente->update(['barbearia_id' => $barbeariaId]);
        }

        if ($cliente->nome === 'Cliente WhatsApp' || $cliente->nome !== $dados['cliente_nome']) {
            $cliente->update(['nome' => $dados['cliente_nome']]);
        }

        if (!empty($dados['whatsapp_id'])) {
            $cliente->update(['whatsapp_id' => $dados['whatsapp_id']]);
        }

        $agendamento = Agendamento::create([
            'barbearia_id' => $barbeariaId,
            'barbeiro_id' => $dados['barbeiro_id'],
            'cliente_id' => $cliente->id,
            'data' => $dados['data'],
            'hora_inicio' => $horaInicio->format('H:i'),
            'hora_fim' => $horaFim->format('H:i'),
            'status' => 'pendente',
            'total' => $servico->preco,
            'origem' => 'bot',
        ]);

        $agendamento->servicos()->attach($servico->id, [
            'preco_praticado' => $servico->preco,
        ]);

        try {
            $adminUsers = User::all();
            Notification::send($adminUsers, new NovoAgendamentoBot($agendamento));
            if ($agendamento->barbeiro) {
                $agendamento->barbeiro->notify(new NovoAgendamentoBot($agendamento));
            }
        } catch (\Exception $e) {
        }

        return $agendamento->fresh(['barbeiro', 'cliente', 'servicos']);
    }
}
