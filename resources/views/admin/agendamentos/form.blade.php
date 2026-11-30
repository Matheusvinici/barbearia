@extends('layouts.app')
@section('title', 'Editar Agendamento')
@section('breadcrumb', 'Agendamentos > Editar')

@php
    $slug = request()->route('barbearia')?->slug;
    $updateUrl = $slug ? route('tenant.admin.agendamentos.update', [$slug, $agendamento]) : route('admin.agendamentos.update', $agendamento);
    $cancelUrl = $slug ? route('tenant.admin.agendamentos.index', $slug) : route('admin.agendamentos.index');
@endphp

@section('content')
<div class="card">
    <div class="card-header"><h5>Editar Agendamento</h5></div>
    <div class="card-body">
        <form action="{{ $updateUrl }}" method="POST">
            @csrf @method('PUT')
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label>Cliente</label>
                    <input type="text" class="form-control" value="{{ $agendamento->cliente->nome }} - {{ $agendamento->cliente->telefone }}" disabled>
                </div>
                <div class="col-md-4 mb-3">
                    <label>Barbeiro</label>
                    <select name="barbeiro_id" class="form-control" required>
                        @foreach($barbeiros as $b)
                        <option value="{{ $b->id }}" {{ $agendamento->barbeiro_id == $b->id ? 'selected' : '' }}>{{ $b->nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label>Data</label>
                    <input type="date" name="data" class="form-control" value="{{ $agendamento->data->format('Y-m-d') }}" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label>Horário Início</label>
                    <input type="time" name="hora_inicio" class="form-control" value="{{ $agendamento->hora_inicio->format('H:i') }}" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label>Fim do encaixe <small class="text-muted">(só para encaixe)</small></label>
                    <input type="time" name="hora_fim_manual" class="form-control" value="{{ $agendamento->hora_fim?->format('H:i') }}">
                </div>
                <div class="col-md-4 mb-3">
                    <label>Status</label>
                    <select name="status" class="form-control" required>
                        @foreach(['pendente', 'confirmado', 'realizado', 'cancelado', 'ausente'] as $s)
                        <option value="{{ $s }}" {{ $agendamento->status == $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label>Serviços</label>
                    <div class="border rounded p-2" style="max-height:150px;overflow-y:auto">
                        @foreach($servicos as $s)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="servico_ids[]"
                                   value="{{ $s->id }}" id="servico{{ $s->id }}"
                                   {{ $agendamento->servicos->contains($s->id) ? 'checked' : '' }}>
                            <label class="form-check-label small" for="servico{{ $s->id }}">
                                {{ $s->nome }} - R$ {{ number_format($s->preco, 2, ',', '.') }}
                            </label>
                        </div>
                        @endforeach
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <label>Forma de Pagamento</label>
                    <select name="forma_pagamento" class="form-control">
                        <option value="">Selecione...</option>
                        @foreach(['Dinheiro','Cartão de Crédito','Cartão de Débito','Pix','Boleto','Plano'] as $fp)
                        <option value="{{ $fp }}" {{ $agendamento->forma_pagamento == $fp ? 'selected' : '' }}>{{ $fp }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-8 mb-3">
                    <div class="form-check mt-4">
                        <input class="form-check-input" type="checkbox" name="usar_plano" value="1" id="usarPlano" {{ $agendamento->usar_plano ? 'checked' : '' }}>
                        <label class="form-check-label" for="usarPlano">Usar cota do plano</label>
                        <small class="d-block text-muted">Se marcado e com plano válido, desconta da cota.</small>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="form-check mt-4">
                        <input class="form-check-input" type="checkbox" name="encaixe" value="1" id="encaixeEdit" {{ $agendamento->encaixe ? 'checked' : '' }}>
                        <label class="form-check-label" for="encaixeEdit">Encaixe (entrou entre horários)</label>
                        <small class="d-block text-muted">Cliente entrou por encaixe, sem horário marcado.</small>
                    </div>
                </div>
                @php $pi = $agendamento->clientePlano ?? $agendamento->plano_info; @endphp
                @if($pi)
                <div class="col-12 mb-3">
                    <div class="alert alert-info small mb-0">
                        <strong>Plano do cliente:</strong> {{ $pi->plano->nome }} · {{ $pi->total_restante }}/{{ $pi->total_contratada }} restantes · Validade: {{ ($pi->vencimento ?? $pi->data_fim)? ($pi->vencimento ?? $pi->data_fim)->format('d/m/Y') : '-' }} @if($pi->expirado) <span class="badge bg-danger">VENCIDO</span> @else <span class="badge bg-success">{{ $pi->dias_para_vencer }} dias</span> @endif @if($pi->pago) <span class="badge bg-success">Pago</span> @else <span class="badge bg-warning text-dark">Pendente</span> @endif<br>
                        @foreach($pi->plano->quotas as $q) @php $usada = $pi->usos->where('servico_id',$q->servico_id)->count(); $rest = max(0,$q->quantidade-$usada); @endphp
                            {{ $q->servico->nome }}: {{ $usada }}/{{ $q->quantidade }} usado ({{ $rest }} restantes) · 
                        @endforeach
                        <br>Agendamento atual: @if($agendamento->dentro_da_cota) <span class="badge bg-success">Dentro da cota</span> @else <span class="badge bg-danger">Fora da cota</span> @endif
                    </div>
                    <input type="hidden" name="cliente_plano_id" value="{{ $pi->id }}">
                </div>
                @endif
                <div class="col-md-12 mb-3">
                    <label>Observações</label>
                    <textarea name="observacoes" class="form-control" rows="2">{{ $agendamento->observacoes }}</textarea>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Atualizar</button>
            <a href="{{ $cancelUrl }}" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</div>
@endsection
