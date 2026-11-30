<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\TenantScoped;
use App\Models\Cliente;
use Carbon\Carbon;
use Illuminate\Http\Request;

class LembreteController extends Controller
{
    use TenantScoped;

    public function index(Request $request)
    {
        $mes = (int) $request->get('mes', Carbon::today()->month);
        $ano = (int) $request->get('ano', Carbon::today()->year);
        if ($mes < 1 || $mes > 12) $mes = Carbon::today()->month;

        $ref = Carbon::create($ano, $mes, 1)->startOfDay();
        $hoje = Carbon::today();

        $query = Cliente::whereNotNull('data_nascimento');
        if ($this->isTenantContext()) {
            $ids = array_values(array_filter($this->tenantIds()));
            $query->where(function ($q) use ($ids) {
                $q->whereNull('barbearia_id');
                if (!empty($ids)) $q->orWhereIn('barbearia_id', $ids);
            });
        } else {
            $query = $this->applyTenantScope($query);
        }
        $clientes = $query->orderBy('nome')->get();

        $barbeariaNome = $this->getTenant()?->nome ?? 'nossa equipe';

        $lista = [];
        foreach ($clientes as $c) {
            try {
                $nasc = $c->data_nascimento instanceof Carbon
                    ? $c->data_nascimento
                    : Carbon::parse($c->data_nascimento);
            } catch (\Throwable $e) {
                continue;
            }

            $prox = Carbon::create($hoje->year, $nasc->month, $nasc->day)->startOfDay();
            // 29/fev em ano não bissexto -> 28/fev
            if ($nasc->month === 2 && $nasc->day === 29 && !$prox->isLeapYear()) {
                $prox = Carbon::create($hoje->year, 2, 28)->startOfDay();
            }
            if ($prox->lt($hoje)) {
                $prox = $prox->copy()->addYear();
                if ($nasc->month === 2 && $nasc->day === 29 && !$prox->isLeapYear()) {
                    $prox = Carbon::create($prox->year, 2, 28)->startOfDay();
                }
            }

            $dias = (int) $hoje->diffInDays($prox, false);
            $idade = $prox->year - $nasc->year;

            $telDigits = preg_replace('/\D/', '', (string) ($c->telefone ?? ''));
            $primeiroNome = trim(explode(' ', (string) $c->nome)[0] ?? $c->nome);
            $msg = "Parabéns, {$primeiroNome}! 🎉 A equipe {$barbeariaNome} te deseja muita saúde, sucesso e felicidade. Que seu novo ciclo seja incrível! 🥳✂️";
            $wa = $telDigits ? 'https://wa.me/55' . $telDigits . '?text=' . rawurlencode($msg) : null;

            $lista[] = [
                'id' => $c->id,
                'nome' => $c->nome,
                'telefone' => $c->telefone ?? '—',
                'nascimento_br' => $nasc->format('d/m/Y'),
                'dia_mes' => $nasc->format('d/m'),
                'mes' => (int) $nasc->month,
                'dia' => (int) $nasc->day,
                'prox_br' => $prox->format('d/m/Y'),
                'prox_iso' => $prox->format('Y-m-d'),
                'dias' => $dias,
                'idade' => $idade,
                'wa' => $wa,
                'search' => mb_strtolower($c->nome . ' ' . ($c->telefone ?? ''), 'UTF-8'),
            ];
        }

        usort($lista, fn($a, $b) => $a['dias'] <=> $b['dias']);

        $totalComData = count($lista);
        $hojeCount = count(array_filter($lista, fn($i) => $i['dias'] === 0));
        $prox7 = count(array_filter($lista, fn($i) => $i['dias'] >= 0 && $i['dias'] <= 7));
        $noMes = count(array_filter($lista, fn($i) => $i['mes'] === $mes));

        // Grade do mês seg→dom igual modelo da agenda
        $mesInicio = $ref->copy()->startOfMonth();
        $mesFim = $ref->copy()->endOfMonth();
        $periodoInicio = $mesInicio->copy()->startOfWeek(Carbon::MONDAY);
        $periodoFim = $mesFim->copy()->endOfWeek(Carbon::SUNDAY);

        $porDia = [];
        foreach ($lista as $item) {
            if ($item['mes'] !== $mes) continue;
            $key = sprintf('%04d-%02d-%02d', $ano, $item['mes'], min($item['dia'], Carbon::create($ano, $mes, 1)->daysInMonth));
            // ajusta 29/fev
            if ($item['dia'] === 29 && $item['mes'] === 2 && !Carbon::create($ano, 2, 1)->isLeapYear()) {
                $key = sprintf('%04d-02-28', $ano);
            }
            $porDia[$key][] = $item;
        }

        $mesGrade = collect();
        $cursor = $periodoInicio->copy();
        while ($cursor->lte($periodoFim)) {
            $semana = collect(range(0, 6))->map(fn($i) => $cursor->copy()->addDays($i))->values();
            $mesGrade->push($semana);
            $cursor->addDays(7);
        }

        $mesesPt = [1=>'janeiro',2=>'fevereiro',3=>'março',4=>'abril',5=>'maio',6=>'junho',7=>'julho',8=>'agosto',9=>'setembro',10=>'outubro',11=>'novembro',12=>'dezembro'];
        $mesLabel = 'Aniversariantes de ' . ($mesesPt[$mes] ?? '') . " de {$ano}";

        $prevMes = $ref->copy()->subMonth();
        $nextMes = $ref->copy()->addMonth();

        return view('admin.lembretes.index', compact(
            'lista', 'totalComData', 'hojeCount', 'prox7', 'noMes',
            'mesGrade', 'porDia', 'mes', 'ano', 'ref', 'mesLabel', 'prevMes', 'nextMes', 'hoje'
        ));
    }
}
