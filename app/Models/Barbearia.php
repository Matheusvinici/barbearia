<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Barbearia extends Model
{
    use HasFactory;

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($barbearia) {
            if (empty($barbearia->slug) && $barbearia->nome) {
                $barbearia->slug = Str::slug($barbearia->nome);
                $base = $barbearia->slug;
                $counter = 1;
                while (static::where('slug', $barbearia->slug)->exists()) {
                    $barbearia->slug = $base . '-' . $counter++;
                }
            }
        });
    }

    protected $fillable = [
        'parent_id',
        'nome',
        'slug',
        'descricao',
        'bairro',
        'cidade',
        'logo',
        'background_image',
        'owner_id',
        'horario_abertura',
        'horario_fechamento',
        'intervalo_minutos',
        'dias_funcionamento',
        'ativo',
        'data_expiracao',
    ];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'data_expiracao' => 'date',
        ];
    }

    public function barbeiros()
    {
        return $this->hasMany(Barbeiro::class);
    }

    public function agendamentos()
    {
        return $this->hasMany(Agendamento::class);
    }

    public function parent()
    {
        return $this->belongsTo(Barbearia::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Barbearia::class, 'parent_id');
    }

    public function filiais()
    {
        return $this->hasMany(Barbearia::class, 'parent_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function servicos()
    {
        return $this->hasMany(Servico::class);
    }

    public function clientes()
    {
        return $this->hasMany(Cliente::class);
    }

    public function despesas()
    {
        return $this->hasMany(Despesa::class);
    }

    public function bloqueios()
    {
        return $this->hasMany(BloqueioAgenda::class);
    }

    public function caixas()
    {
        return $this->hasMany(Caixa::class);
    }

    public function isMatriz()
    {
        return is_null($this->parent_id);
    }

    public function tenantTreeIds(): array
    {
        if ($this->isMatriz()) {
            return $this->children()->pluck('id')->push($this->id)->all();
        }
        // Filial enxerga apenas os próprios dados (isolamento estrito).
        // A matriz já enxerga a rede toda pelo branch acima.
        return [$this->id];
    }

    public function getLogoUrlAttribute()
    {
        if ($this->logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->logo)) {
            return asset('storage/' . $this->logo);
        }
        return asset('images/logo.jpg');
    }

    public function getBackgroundUrlAttribute()
    {
        if ($this->background_image && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->background_image)) {
            return asset('storage/' . $this->background_image);
        }
        return asset('images/frenteBarbearia.jpg');
    }

    public function avaliacoes()
    {
        return $this->hasMany(Avaliacao::class);
    }

    public function avaliacoesAprovadas()
    {
        return $this->hasMany(Avaliacao::class)->whereNotNull('resposta');
    }

    public function usuarios()
    {
        return $this->belongsToMany(User::class, 'barbearia_user')
            ->withPivot('ativo');
    }

    public function isAtiva(): bool
    {
        if (!$this->ativo) return false;
        if ($this->data_expiracao && $this->data_expiracao->isBefore(now()->startOfDay())) {
            static::withoutEvents(fn () => static::where('id', $this->id)->update(['ativo' => false]));
            return false;
        }
        return true;
    }

    public function getDiasParaExpiracaoAttribute(): ?int
    {
        if (!$this->data_expiracao) return null;
        return (int) now()->startOfDay()->diffInDays($this->data_expiracao, false);
    }
}
