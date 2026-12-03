<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClientePlano extends Model
{
    use HasFactory;

    protected $fillable = [
        'barbearia_id',
        'cliente_id',
        'plano_id',
        'data_inicio',
        'data_fim',
        'vencimento',
        'valor_total',
        'valor_pago',
        'forma_pagamento',
        'pago',
        'pago_em',
        'ativo',
        'observacoes',
        'cpf',
        'bonus_quotas',
        'debito_transferido',
        'renovado_de_id',
    ];

    protected $table = 'cliente_plano';

    protected function casts(): array
    {
        return [
            'data_inicio' => 'date',
            'data_fim' => 'date',
            'vencimento' => 'date',
            'valor_total' => 'decimal:2',
            'valor_pago' => 'decimal:2',
            'pago' => 'boolean',
            'pago_em' => 'datetime',
            'ativo' => 'boolean',
            'bonus_quotas' => 'array',
            'debito_transferido' => 'decimal:2',
        ];
    }

    public function barbearia()
    {
        return $this->belongsTo(Barbearia::class);
    }

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function plano()
    {
        return $this->belongsTo(Plano::class);
    }

    public function usos()
    {
        return $this->hasMany(ClientePlanoUso::class);
    }

    public function renovadoDe()
    {
        return $this->belongsTo(ClientePlano::class, 'renovado_de_id');
    }

    public function renovacoes()
    {
        return $this->hasMany(ClientePlano::class, 'renovado_de_id');
    }

    public function caixaMovimentacoes()
    {
        return $this->morphMany(CaixaMovimentacao::class, 'origem', 'origem_type', 'origem_id');
    }

    /** Bônus herdado na renovação: [servico_id => qtd] */
    public function getBonusQuotasArray(): array
    {
        $b = $this->bonus_quotas ?? [];
        if (is_string($b)) {
            $b = json_decode($b, true) ?: [];
        }
        return is_array($b) ? $b : [];
    }

    /** Quota efetiva = base do plano + bônus herdado */
    public function getQuotaEfetiva(int $servicoId): int
    {
        $base = $this->plano?->quotas->where('servico_id', $servicoId)->first()?->quantidade ?? 0;
        $bonus = (int) ($this->getBonusQuotasArray()[$servicoId] ?? 0);
        return $base + $bonus;
    }

    // Cotas restantes por serviço (base do plano + bônus herdado na renovação)
    public function getSaldoAttribute()
    {
        if (!$this->relationLoaded('plano')) {
            $this->load('plano.quotas');
        }
        if (!$this->relationLoaded('usos')) {
            $this->load('usos');
        }
        $bonus = $this->getBonusQuotasArray();
        // Serviços só do plano
        $rows = $this->plano->quotas->map(function ($q) use ($bonus) {
            $usos = $this->usos->where('servico_id', $q->servico_id)->count();
            $efetiva = $q->quantidade + (int) ($bonus[$q->servico_id] ?? 0);
            return [
                'servico_id' => $q->servico_id,
                'contratada' => $efetiva,
                'base' => $q->quantidade,
                'bonus' => (int) ($bonus[$q->servico_id] ?? 0),
                'usada' => $usos,
                'restante' => max(0, $efetiva - $usos),
            ];
        });
        // Bônus de serviços que não existem mais no plano atual (ex: trocou de plano)
        foreach ($bonus as $sid => $qtd) {
            if (!$this->plano->quotas->where('servico_id', (int) $sid)->count() && $qtd > 0) {
                $usos = $this->usos->where('servico_id', (int) $sid)->count();
                $rows->push([
                    'servico_id' => (int) $sid,
                    'contratada' => (int) $qtd,
                    'base' => 0,
                    'bonus' => (int) $qtd,
                    'usada' => $usos,
                    'restante' => max(0, (int) $qtd - $usos),
                ]);
            }
        }
        return $rows;
    }

    public function getValidadeAttribute()
    {
        return $this->vencimento ?? $this->data_fim;
    }

    public function getExpiradoAttribute(): bool
    {
        $v = $this->validade;
        if (!$v) return false;
        return $v->isPast();
    }

    public function getDiasParaVencerAttribute(): ?int
    {
        $v = $this->validade;
        if (!$v) return null;
        return (int) now()->startOfDay()->diffInDays($v, false);
    }

    public function getTotalContratadaAttribute()
    {
        $base = $this->plano?->quotas->sum('quantidade') ?? 0;
        return $base + array_sum($this->getBonusQuotasArray());
    }

    public function getTotalUsadaAttribute()
    {
        return $this->usos->count();
    }

    public function getTotalRestanteAttribute()
    {
        return max(0, $this->total_contratada - $this->total_usada);
    }

    public function isServicoDentroDaCota(int $servicoId, ?int $ignoreAgendamentoId = null): bool
    {
        if ($this->expirado || !$this->pago || !$this->ativo) return false;
        $efetiva = $this->getQuotaEfetiva($servicoId);
        if ($efetiva <= 0) return false;
        $usosCount = $this->usos->where('servico_id', $servicoId)->count();
        // Se já existe uso para o agendamento sendo verificado, desconta 1 (não contar o próprio)
        if ($ignoreAgendamentoId) {
            $temUsoDoAgendamento = $this->usos->where('agendamento_id', $ignoreAgendamentoId)->where('servico_id', $servicoId)->isNotEmpty();
            if ($temUsoDoAgendamento) $usosCount--; // não contar o próprio agendamento
        }
        return $usosCount < $efetiva;
    }

    public function getCotaRestanteParaServico(int $servicoId): int
    {
        $efetiva = $this->getQuotaEfetiva($servicoId);
        if ($efetiva <= 0) return 0;
        $usada = $this->usos->where('servico_id', $servicoId)->count();
        return max(0, $efetiva - $usada);
    }
}
