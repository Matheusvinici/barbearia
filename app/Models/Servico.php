<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Servico extends Model
{
    use HasFactory;

    protected $fillable = [
        'barbearia_id',
        'nome',
        'descricao',
        'foto',
        'preco',
        'duracao_minutos',
        'ativo',
    ];

    public function getFotoUrlAttribute()
    {
        if (!$this->foto) {
            return null;
        }
        // Se o banco aponta para um arquivo que não existe mais no disco
        // (troca de hospedagem / redeploy sem volume), retorna null para a
        // view exibir o ícone fallback em vez de imagem quebrada.
        if (!\Illuminate\Support\Facades\Storage::disk('public')->exists($this->foto)) {
            return null;
        }
        return asset('storage/' . $this->foto);
    }

    protected function casts(): array
    {
        return [
            'preco' => 'decimal:2',
            'ativo' => 'boolean',
        ];
    }

    public function agendamentos()
    {
        return $this->belongsToMany(Agendamento::class, 'agendamento_servico')
            ->withPivot('preco_praticado')
            ->withTimestamps();
    }

    public function barbearia()
    {
        return $this->belongsTo(Barbearia::class);
    }

    public function barbeiros()
    {
        return $this->belongsToMany(Barbeiro::class, 'barbeiro_servico')
            ->withTimestamps();
    }
}
