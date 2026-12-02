<?php

namespace App\Console\Commands;

use App\Models\Barbearia;
use App\Models\Servico;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class VerificarFotos extends Command
{
    protected $signature = 'fotos:verificar {--limpar : Limpa do banco as referências para arquivos inexistentes (mostra ícone fallback)}';
    protected $description = 'Lista serviços/barbearias cujo arquivo de foto não existe mais no storage';

    public function handle()
    {
        $disk = Storage::disk('public');
        $orfas = 0;

        $this->info('== Serviços ==');
        foreach (Servico::whereNotNull('foto')->get(['id', 'nome', 'foto', 'barbearia_id']) as $s) {
            if (!$disk->exists($s->foto)) {
                $orfas++;
                $this->warn("#{$s->id} [barbearia {$s->barbearia_id}] {$s->nome} -> {$s->foto} (ARQUIVO AUSENTE)");
                if ($this->option('limpar')) {
                    $s->update(['foto' => null]);
                    $this->line('   -> referência limpa do banco.');
                }
            }
        }

        $this->info('== Barbearias (logo/background) ==');
        foreach (Barbearia::get(['id', 'nome', 'logo', 'background_image']) as $b) {
            foreach (['logo' => $b->logo, 'background_image' => $b->background_image] as $campo => $path) {
                if ($path && !$disk->exists($path)) {
                    $orfas++;
                    $this->warn("#{$b->id} {$b->nome} :: {$campo} -> {$path} (ARQUIVO AUSENTE)");
                    if ($this->option('limpar')) {
                        $b->update([$campo => null]);
                        $this->line('   -> referência limpa do banco.');
                    }
                }
            }
        }

        if ($orfas === 0) {
            $this->info('OK: nenhuma foto órfã. Todos os arquivos referenciados existem no disco.');
        } else {
            $this->error("Total de referências órfãs: {$orfas}");
            if (!$this->option('limpar')) {
                $this->line('Rode com --limpar para limpar as referências quebradas do banco (volta a exibir ícone/fallback).');
                $this->line('Para recuperar os arquivos, restaure o backup: bash scripts/restore-storage.sh <arquivo.tar.gz>');
            }
        }

        // Diagnóstico do ambiente
        $this->line('');
        $this->info('== Ambiente ==');
        $this->line('Disk public root: ' . $disk->path(''));
        $this->line('public/storage existe: ' . (is_link(public_path('storage')) || is_dir(public_path('storage')) ? 'SIM' : 'NÃO'));
        if (is_link(public_path('storage'))) {
            $this->line('public/storage aponta para: ' . readlink(public_path('storage')));
        }

        return 0;
    }
}
