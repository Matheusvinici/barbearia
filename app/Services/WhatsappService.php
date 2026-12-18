<?php

namespace App\Services;

use App\Models\Agendamento;
use Illuminate\Support\Facades\Log;
use Twilio\Rest\Client;

/**
 * Envio de mensagens pelo WhatsApp oficial (Twilio).
 * Sem credenciais configuradas, os envios são ignorados com segurança.
 */
class WhatsappService
{
    public function configurado(): bool
    {
        return (bool) (config('services.twilio.sid')
            && config('services.twilio.token')
            && config('services.twilio.from'));
    }

    public function destino(string $numero): string
    {
        $digitos = preg_replace('/\D/', '', $numero);
        if (str_starts_with($digitos, 'whatsapp')) {
            return $digitos;
        }
        return 'whatsapp:+' . $digitos;
    }

    public function origem(): string
    {
        $from = (string) config('services.twilio.from');
        $from = trim($from);
        if ($from === '') {
            return $from;
        }
        if (str_starts_with($from, 'whatsapp:')) {
            return $from;
        }
        return 'whatsapp:+' . preg_replace('/\D/', '', $from);
    }

    public function enviar(string $para, string $mensagem): bool
    {
        if (!$this->configurado()) {
            return false;
        }

        try {
            $client = new Client(
                config('services.twilio.sid'),
                config('services.twilio.token')
            );
            $client->messages->create($this->destino($para), [
                'from' => $this->origem(),
                'body' => $mensagem,
            ]);
            return true;
        } catch (\Exception $e) {
            Log::warning('Falha ao enviar WhatsApp (Twilio): ' . $e->getMessage());
            return false;
        }
    }

    public function mensagemConfirmacao(Agendamento $ag): string
    {
        $ag->loadMissing(['barbeiro', 'cliente', 'servicos']);
        $data = $ag->data instanceof \Carbon\Carbon ? $ag->data->format('d/m/Y') : $ag->data;
        $hora = $ag->hora_inicio instanceof \Carbon\Carbon ? $ag->hora_inicio->format('H:i') : substr((string) $ag->hora_inicio, 0, 5);
        $servico = $ag->servicos->first();
        $valor = $servico ? 'R$ ' . number_format((float) ($servico->pivot->preco_praticado ?? $servico->preco ?? 0), 2, ',', '.') : '';

        return "🎉 *Agendamento confirmado!*\n\n"
            . "👤 *Cliente:* {$ag->cliente->nome}\n"
            . "📅 *Data:* {$data}\n"
            . "🕐 *Horário:* {$hora}\n"
            . "👨‍🦰 *Barbeiro:* {$ag->barbeiro->nome}\n"
            . "💈 *Serviço:* " . ($servico->nome ?? '-') . "\n"
            . ($valor !== '' ? "💰 *Valor:* {$valor}\n" : '')
            . "\n🕐 Enviaremos um lembrete 1h antes!";
    }

    public function mensagemNovoAgendamentoBarbeiro(Agendamento $ag): string
    {
        $ag->loadMissing(['barbeiro', 'cliente', 'servicos']);
        $data = $ag->data instanceof \Carbon\Carbon ? $ag->data->format('d/m/Y') : $ag->data;
        $hora = $ag->hora_inicio instanceof \Carbon\Carbon ? $ag->hora_inicio->format('H:i') : substr((string) $ag->hora_inicio, 0, 5);

        return "🆕 *Novo Agendamento (WhatsApp)!*\n\n"
            . "👤 *Cliente:* {$ag->cliente->nome}\n"
            . "💈 *Serviço:* " . $ag->servicos->pluck('nome')->implode(', ') . "\n"
            . "📅 *Data:* {$data}\n"
            . "🕐 *Horário:* {$hora}";
    }
}
