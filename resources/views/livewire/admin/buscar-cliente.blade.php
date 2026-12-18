<div>
    <input type="hidden" name="cliente_id" value="{{ $cliente_id }}" id="clienteIdHidden">

    @if($cliente_id)
        <div class="input-group">
            <input type="text" class="form-control" value="{{ $search }}" disabled>
            <button type="button" class="btn btn-outline-secondary" wire:click="limparSelecao">
                <i class="fas fa-times"></i>
            </button>
        </div>
        @if(!$clienteTemNascimento)
        <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small" style="border-radius:10px;">
            <strong>{{ $clienteNome ?: 'Cliente' }}</strong> ainda não tem data de nascimento.
            Informe para atualizar o cadastro:
            <div class="d-flex gap-2 mt-2">
                <input type="date" class="form-control form-control-sm" wire:model="nascimentoAtualizar" max="{{ date('Y-m-d') }}">
                <button type="button" class="btn btn-sm btn-warning" wire:click="salvarNascimento">Salvar</button>
            </div>
            @error('nascimentoAtualizar') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
        </div>
        @endif
    @else
        <input type="text" class="form-control" wire:model.live.debounce.300ms="search"
               placeholder="Digite nome ou telefone do cliente..." autocomplete="off">

        @if(strlen($search) >= 2)
            <div class="list-group mt-1" style="max-height:200px;overflow-y:auto">
                @forelse($resultados as $c)
                    <button type="button" class="list-group-item list-group-item-action py-2" wire:key="cliente-{{ $c->id }}"
                            wire:click="select({{ $c->id }})">
                        <strong>{{ $c->nome }}</strong>
                        <small class="text-muted ms-2">{{ $c->telefone }}</small>
                    </button>
                @empty
                    <div class="list-group-item text-muted small py-2">
                        Nenhum cliente encontrado.
                    </div>
                @endforelse
            </div>

            <div class="border rounded p-3 bg-light mt-2">
                <h6 class="mb-2"><i class="fas fa-plus-circle"></i> Cadastrar Novo Cliente</h6>
                <div class="mb-2">
                    <input type="text" class="form-control form-control-sm" wire:model="nome" placeholder="Nome completo">
                    @error('nome') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="mb-2">
                    <input type="tel" class="form-control form-control-sm" wire:model="telefone" placeholder="Telefone com DDD"
                           oninput="this.value=this.value.replace(/\D/g,'').replace(/^(\d{2})(\d{5})(\d{4}).*/,'($1) $2-$3')">
                    @error('telefone') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="mb-2">
                    <input type="date" class="form-control form-control-sm" wire:model="data_nascimento" title="Data de nascimento (opcional)">
                    @error('data_nascimento') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <button type="button" class="btn btn-sm btn-primary btn-block w-100" wire:click="create">
                    <i class="fas fa-check"></i> Cadastrar e Selecionar
                </button>
            </div>
        @endif
    @endif
</div>
