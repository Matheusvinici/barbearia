<?php

namespace App\Http\Controllers\Bot;

use App\Http\Controllers\Controller;
use App\Models\Barbeiro;
use App\Models\Cliente;
use App\Models\Servico;
use App\Models\WhatsappSessao;
use App\Services\AgendamentoBotService;
use App\Services\DisponibilidadeService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Twilio\Security\RequestValidator;
use Twilio\TwiML\MessagingResponse;

/**
 * Webhook oficial do WhatsApp via Twilio.
 *
 * O cliente agenda pelo Zap (barbeiro → dia → horário → serviço → confirmação)
 * e recebe a mensagem de confirmação no próprio Zap. O agendamento cai no
 * perfil de agendamentos com origem 'bot', como o fluxo atual.
 */
class WhatsappController extends Controller
{
    public function webhook(
        Request $request,
        DisponibilidadeService $disponibilidade,
        AgendamentoBotService $botService,
        WhatsappService $whatsapp
    ) {
        if (!$this->assinaturaValida($request)) {
            return response('Assinatura inválida.', 403);
        }

        $de = (string) $request->input('From', '');
        $texto = trim((string) $request->input('Body', ''));
        $telefone = preg_replace('/\D/', '', $de);

        if ($telefone === '') {
            return $this->twiml('❌ Não consegui identificar seu número. Tente novamente.');
        }

        $sessao = WhatsappSessao::firstOrCreate(
            ['telefone' => $telefone],
            ['etapa' => 'inicio', 'dados' => []]
        );

        $resposta = $this->processar($texto, $sessao, $disponibilidade, $botService, $whatsapp);

        return response($resposta, 200, ['Content-Type' => 'text/xml']);
    }

    private function assinaturaValida(Request $request): bool
    {
        $token = (string) config('services.twilio.token');
        if (!config('services.twilio.verify_signature', true) || $token === '') {
            return true;
        }

        $assinatura = (string) $request->header('X-Twilio-Signature', '');
        if ($assinatura === '') {
            return false;
        }

        $url = $request->fullUrl();
        $params = $request->request->all();

        try {
            $validator = new RequestValidator($token);
            return $validator->validate($assinatura, $url, $params);
        } catch (\Exception $e) {
            return false;
        }
    }

    private function twiml(string $texto): string
    {
        $resp = new MessagingResponse();
        $resp->message($texto);
        return (string) $resp;
    }

    private function processar(
        string $texto,
        WhatsappSessao $sessao,
        DisponibilidadeService $disponibilidade,
        AgendamentoBotService $botService,
        WhatsappService $whatsapp
    ): string {
        $minusculo = mb_strtolower(trim($texto), 'UTF-8');

        if (in_array($minusculo, ['0', 'sair', 'cancelar'], true)) {
            $sessao->delete();
            return $this->twiml('✅ Atendimento encerrado. Mande qualquer mensagem quando quiser voltar.');
        }

        if ($minusculo === 'voltar') {
            return $this->voltar($sessao, $disponibilidade);
        }

        return match ($sessao->etapa) {
            'inicio' => $this->etapaInicio($sessao),
            'nome' => $this->etapaNome($sessao, $texto),
            'barbeiro' => $this->etapaBarbeiro($sessao, $texto, $disponibilidade),
            'dia' => $this->etapaDia($sessao, $texto, $disponibilidade),
            'hora' => $this->etapaHora($sessao, $texto, $disponibilidade),
            'servico' => $this->etapaServico($sessao, $texto),
            'confirmar' => $this->etapaConfirmar($sessao, $texto, $botService, $whatsapp),
            default => $this->etapaInicio(WhatsappSessao::where('telefone', $sessao->telefone)->firstOrFail()),
        };
    }

    private function menu(string $titulo, array $itens, string $extra = ''): string
    {
        $txt = "*{$titulo}*\n";
        if ($extra !== '') {
            $txt .= "\n{$extra}\n";
        }
        foreach ($itens as $i => $item) {
            $txt .= "\n*" . ($i + 1) . "* - {$item}";
        }
        return $txt . "\n\n*0* - ❌ Sair\n*voltar* - 🔙 Voltar";
    }

    private function selecao(array $lista, string $texto): ?int
    {
        $idx = (int) trim($texto);
        if ($idx < 1 || $idx > count($lista)) {
            return null;
        }
        return $idx - 1;
    }

    private function etapaInicio(WhatsappSessao $sessao): string
    {
        $cliente = $this->localizarCliente($sessao->telefone);
        if ($cliente) {
            $sessao->update(['etapa' => 'barbeiro', 'dados' => ['cliente_nome' => $cliente->nome]]);
            return $this->menuBarbeiros($sessao, "Olá *{$cliente->nome}*! Vamos agendar? ✂️");
        }

        $sessao->update(['etapa' => 'nome', 'dados' => []]);
        return $this->twiml("✂️ *Bem-vindo à Barbearia!*\n\nAntes de agendar, preciso saber seu nome.\n\nDigite seu *nome completo* abaixo:");
    }

    private function etapaNome(WhatsappSessao $sessao, string $texto): string
    {
        if (mb_strlen(trim($texto), 'UTF-8') < 2) {
            return $this->twiml('❌ Nome inválido. Digite seu nome completo:');
        }
        $sessao->update(['etapa' => 'barbeiro', 'dados' => ['cliente_nome' => trim($texto)]]);
        return $this->menuBarbeiros($sessao);
    }

    private function menuBarbeiros(WhatsappSessao $sessao, string $intro = '🪒 Selecione o Barbeiro'): string
    {
        $barbeiros = Barbeiro::where('ativo', true)->orderBy('nome')->get(['id', 'nome']);
        if ($barbeiros->isEmpty()) {
            $sessao->delete();
            return $this->twiml('Desculpe, não temos barbeiros disponíveis no momento.');
        }
        $sessao->setDado('barbeiros', $barbeiros->map(fn ($b) => ['id' => $b->id, 'nome' => $b->nome])->all());
        $sessao->etapa = 'barbeiro';
        $sessao->save();

        $itens = $barbeiros->map(fn ($b) => "👨‍🦰 {$b->nome}")->all();
        return $this->twiml($this->menu('Barbeiros', $itens, $intro . "\n\nResponda com o número desejado:"));
    }

    private function etapaBarbeiro(WhatsappSessao $sessao, string $texto, DisponibilidadeService $disponibilidade): string
    {
        $lista = $sessao->dado('barbeiros', []);
        $pos = $this->selecao($lista, $texto);
        if ($pos === null) {
            return $this->twiml('❌ Número inválido. Digite o número do barbeiro desejado.');
        }
        $barbeiro = $lista[$pos];
        $sessao->setDado('barbeiro', $barbeiro);
        $sessao->save();
        return $this->menuDias($sessao, $disponibilidade);
    }

    private function menuDias(WhatsappSessao $sessao, DisponibilidadeService $disponibilidade): string
    {
        $barbeiro = $sessao->dado('barbeiro');
        $dias = array_slice($disponibilidade->diasDisponiveis((int) $barbeiro['id']), 0, 14);
        if (empty($dias)) {
            return $this->twiml("😕 Nenhum dia disponível para *{$barbeiro['nome']}* nos próximos dias. Digite *voltar* para escolher outro barbeiro ou *0* para sair.");
        }
        $sessao->setDado('dias', $dias);
        $sessao->etapa = 'dia';
        $sessao->save();

        $itens = array_map(fn ($d) => "📅 {$d['label']}", $dias);
        return $this->twiml($this->menu("Dias - {$barbeiro['nome']}", $itens, 'Responda com o número desejado:'));
    }

    private function etapaDia(WhatsappSessao $sessao, string $texto, DisponibilidadeService $disponibilidade): string
    {
        $lista = $sessao->dado('dias', []);
        $pos = $this->selecao($lista, $texto);
        if ($pos === null) {
            return $this->twiml('❌ Número inválido. Digite o número do dia desejado.');
        }
        $sessao->setDado('dia', $lista[$pos]);
        $sessao->save();
        return $this->menuHoras($sessao, $disponibilidade);
    }

    private function menuHoras(WhatsappSessao $sessao, DisponibilidadeService $disponibilidade): string
    {
        $barbeiro = $sessao->dado('barbeiro');
        $dia = $sessao->dado('dia');
        $horas = $disponibilidade->horarios((int) $barbeiro['id'], $dia['data']);
        if (empty($horas)) {
            return $this->twiml("😕 Sem horários livres em *{$dia['label']}*. Digite *voltar* para escolher outro dia ou *0* para sair.");
        }
        $sessao->setDado('horas', $horas);
        $sessao->etapa = 'hora';
        $sessao->save();

        $itens = array_map(fn ($h) => "🕐 {$h}", $horas);
        return $this->twiml($this->menu('Horários Disponíveis', $itens, "Data: *{$dia['label']}*\n\nResponda com o número desejado:"));
    }

    private function etapaHora(WhatsappSessao $sessao, string $texto, DisponibilidadeService $disponibilidade): string
    {
        $lista = $sessao->dado('horas', []);
        $pos = $this->selecao($lista, $texto);
        if ($pos === null) {
            return $this->twiml('❌ Número inválido. Digite o número do horário desejado.');
        }
        $sessao->setDado('hora', $lista[$pos]);
        $sessao->save();
        return $this->menuServicos($sessao);
    }

    private function menuServicos(WhatsappSessao $sessao): string
    {
        $servicos = Servico::where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'preco']);
        if ($servicos->isEmpty()) {
            $sessao->delete();
            return $this->twiml('😕 Não há serviços disponíveis no momento.');
        }
        $sessao->setDado('servicos', $servicos->map(fn ($s) => [
            'id' => $s->id, 'nome' => $s->nome, 'preco' => (float) $s->preco,
        ])->all());
        $sessao->etapa = 'servico';
        $sessao->save();

        $itens = $servicos->map(fn ($s) => '💈 ' . $s->nome . ' - R$ ' . number_format((float) $s->preco, 2, ',', '.'))->all();
        return $this->twiml($this->menu('Selecione o Serviço', $itens, 'Responda com o número desejado:'));
    }

    private function etapaServico(WhatsappSessao $sessao, string $texto): string
    {
        $lista = $sessao->dado('servicos', []);
        $pos = $this->selecao($lista, $texto);
        if ($pos === null) {
            return $this->twiml('❌ Número inválido. Digite o número do serviço desejado.');
        }
        $servico = $lista[$pos];
        $sessao->setDado('servico', $servico);
        $sessao->etapa = 'confirmar';
        $sessao->save();

        $dia = $sessao->dado('dia');
        $msg = "✅ *Confirme seu agendamento:*\n\n"
            . "👨‍🦰 *Barbeiro:* {$sessao->dado('barbeiro')['nome']}\n"
            . "📅 *Data:* {$dia['label']}\n"
            . "🕐 *Horário:* {$sessao->dado('hora')}\n"
            . "💈 *Serviço:* {$servico['nome']}\n"
            . "💰 *Valor:* R$ " . number_format((float) $servico['preco'], 2, ',', '.')
            . "\n\nResponda *SIM* para confirmar, *NÃO* para recomeçar ou *0* para sair.";
        return $this->twiml($msg);
    }

    private function etapaConfirmar(
        WhatsappSessao $sessao,
        string $texto,
        AgendamentoBotService $botService,
        WhatsappService $whatsapp
    ): string {
        $minusculo = mb_strtolower(trim($texto), 'UTF-8');
        if (in_array($minusculo, ['sim', 's', '1', 'confirmar', 'confirmo'], true)) {
            try {
                $telefone = $sessao->telefone;
                $agendamento = $botService->criar([
                    'barbeiro_id' => $sessao->dado('barbeiro')['id'],
                    'servico_id' => $sessao->dado('servico')['id'],
                    'data' => $sessao->dado('dia')['data'],
                    'hora' => $sessao->dado('hora'),
                    'cliente_nome' => $sessao->dado('cliente_nome', 'Cliente WhatsApp'),
                    'cliente_telefone' => $telefone,
                    'whatsapp_id' => $telefone,
                ]);
                $sessao->delete();

                $this->avisarBarbeiro($agendamento, $whatsapp);

                return $this->twiml($whatsapp->mensagemConfirmacao($agendamento)
                    . "\n\nDigite qualquer mensagem para um novo agendamento ou *0* para sair.");
            } catch (\Exception $e) {
                report($e);
                $sessao->etapa = 'servico';
                $sessao->save();
                return $this->twiml('❌ Erro ao confirmar agendamento. Tente novamente.');
            }
        }

        if (in_array($minusculo, ['não', 'nao', 'n', '2'], true)) {
            $sessao->etapa = 'inicio';
            $sessao->save();
            return $this->etapaInicio($sessao);
        }

        return $this->twiml('Responda com *SIM* para confirmar, *NÃO* para recomeçar ou *0* para sair.');
    }

    private function voltar(WhatsappSessao $sessao, DisponibilidadeService $disponibilidade): string
    {
        $ordem = ['nome' => 'inicio', 'barbeiro' => 'inicio', 'dia' => 'barbeiro', 'hora' => 'dia', 'servico' => 'hora', 'confirmar' => 'servico'];
        $etapa = $ordem[$sessao->etapa] ?? 'inicio';

        if ($etapa === 'inicio') {
            return $this->etapaInicio($sessao);
        }
        if ($etapa === 'barbeiro') {
            return $this->menuBarbeiros($sessao);
        }

        $sessao->etapa = $etapa;
        $sessao->save();

        return match ($etapa) {
            'dia' => $this->menuDias($sessao, $disponibilidade),
            'hora' => $this->menuHoras($sessao, $disponibilidade),
            'servico' => $this->menuServicos($sessao),
            default => $this->etapaInicio($sessao),
        };
    }

    private function avisarBarbeiro($agendamento, WhatsappService $whatsapp): void
    {
        try {
            $telefone = preg_replace('/\D/', '', (string) ($agendamento->barbeiro->telefone ?? ''));
            if ($telefone === '') {
                return;
            }
            if ($whatsapp->enviar($telefone, $whatsapp->mensagemNovoAgendamentoBarbeiro($agendamento))) {
                $agendamento->update(['barber_notified_at' => now()]);
            }
        } catch (\Exception $e) {
            report($e);
        }
    }

    private function localizarCliente(string $telefone): ?Cliente
    {
        $candidatos = array_unique(array_filter([
            $telefone,
            preg_replace('/^55/', '', $telefone),
            '55' . ltrim($telefone, '0'),
        ]));

        return Cliente::where(function ($q) use ($candidatos) {
            foreach ($candidatos as $c) {
                $q->orWhere('telefone', $c)->orWhere('whatsapp_id', $c);
            }
        })->where('nome', '!=', 'Cliente WhatsApp')->first(['nome']);
    }
}
