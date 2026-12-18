<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WhatsappSessao extends Model
{
    use HasFactory;

    protected $table = 'whatsapp_sessoes';

    protected $fillable = [
        'telefone',
        'etapa',
        'dados',
    ];

    protected function casts(): array
    {
        return [
            'dados' => 'array',
        ];
    }

    public function dado(string $chave, $padrao = null)
    {
        return $this->dados[$chave] ?? $padrao;
    }

    public function setDado(string $chave, $valor): static
    {
        $dados = $this->dados ?? [];
        $dados[$chave] = $valor;
        $this->dados = $dados;
        return $this;
    }
}
