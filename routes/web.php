<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Site\LandingController;
use App\Http\Controllers\Site\AuthController as SiteAuthController;
use App\Http\Controllers\Site\TenantAuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\BarbeiroController;
use App\Http\Controllers\Admin\ServicoController;
use App\Http\Controllers\Admin\ClienteController;
use App\Http\Controllers\Admin\AgendamentoController;
use App\Http\Controllers\Admin\BloqueioController;
use App\Http\Controllers\Admin\DespesaController;
use App\Http\Controllers\Admin\CaixaController;
use App\Http\Controllers\Admin\RelatorioController;
use App\Http\Controllers\Admin\ConfiguracaoController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PlanoController;
use App\Http\Controllers\Admin\ClientePlanoController;
use App\Http\Controllers\Admin\BarbeariaController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\AvaliacaoController;
use App\Http\Controllers\Admin\SecretariaController;
use App\Http\Controllers\Admin\ProdutoController;
use App\Http\Controllers\Admin\VendaController;
use App\Http\Controllers\Admin\MonitoramentoController;
use App\Http\Controllers\Admin\LembreteController;
use App\Http\Controllers\Barbeiro\AuthController as BarberAuthController;
use App\Http\Controllers\Barbeiro\DashboardController as BarberDashboardController;
use App\Http\Controllers\Barbeiro\AgendamentoController as BarberAgendamentoController;

// =====================
// Landing Page
// =====================
Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::get('/admin-login', [LandingController::class, 'adminAccess'])->name('admin.access');

// =====================
// Legacy Routes (must be BEFORE tenant wildcard to avoid conflict)
// =====================

// Legacy site client login
Route::get('/site/login', [SiteAuthController::class, 'showLoginForm'])->name('site.login');
Route::post('/entrar', [SiteAuthController::class, 'login'])->name('site.login.store');

Route::prefix('site')->name('site.')->group(function () {
    Route::get('/agendar', \App\Livewire\Site\AgendarWizard::class)->name('agendar');
    Route::get('/meus-agendamentos', \App\Livewire\Site\MeusAgendamentos::class)->name('meus-agendamentos');
    Route::post('/logout', [SiteAuthController::class, 'logout'])->name('logout');
    Route::post('/push/subscribe', [\App\Http\Controllers\Api\PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/unsubscribe', [\App\Http\Controllers\Api\PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
});

// Legacy admin (super admin)
Route::middleware(['auth:web,barbeiro'])->group(function () {
    Route::get('/home', [DashboardController::class, 'index'])->name('home');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('barbeiros', BarbeiroController::class)->names([
            'index' => 'barbeiros.index',
            'create' => 'barbeiros.create',
            'store' => 'barbeiros.store',
            'show' => 'barbeiros.show',
            'edit' => 'barbeiros.edit',
            'update' => 'barbeiros.update',
            'destroy' => 'barbeiros.destroy',
        ]);
        Route::post('/barbeiros/{barbeiro}/toggle', [BarbeiroController::class, 'toggleAtivo'])->name('barbeiros.toggle');

        Route::resource('servicos', ServicoController::class)->names([
            'index' => 'servicos.index',
            'create' => 'servicos.create',
            'store' => 'servicos.store',
            'show' => 'servicos.show',
            'edit' => 'servicos.edit',
            'update' => 'servicos.update',
            'destroy' => 'servicos.destroy',
        ]);
        Route::post('/servicos/{servico}/replicar', [ServicoController::class, 'replicar'])->name('servicos.replicar');

        Route::resource('produtos', ProdutoController::class)->names([
            'index' => 'produtos.index',
            'store' => 'produtos.store',
            'update' => 'produtos.update',
            'destroy' => 'produtos.destroy',
        ]);

        Route::get('/vendas', [VendaController::class, 'index'])->name('vendas.index');
        Route::get('/vendas/create', [VendaController::class, 'create'])->name('vendas.create');
        Route::post('/vendas', [VendaController::class, 'store'])->name('vendas.store');
        Route::get('/vendas/{venda}/edit', [VendaController::class, 'edit'])->name('vendas.edit');
        Route::put('/vendas/{venda}', [VendaController::class, 'update'])->name('vendas.update');
        Route::delete('/vendas/{venda}', [VendaController::class, 'destroy'])->name('vendas.destroy');

        Route::resource('clientes', ClienteController::class)->names([
            'index' => 'clientes.index',
            'create' => 'clientes.create',
            'store' => 'clientes.store',
            'show' => 'clientes.show',
            'edit' => 'clientes.edit',
            'update' => 'clientes.update',
            'destroy' => 'clientes.destroy',
        ]);
        Route::get('/clientes/search/ajax', [ClienteController::class, 'search'])->name('clientes.search');

        Route::get('/monitoramento', [MonitoramentoController::class, 'index'])->name('monitoramento.index');
        Route::get('/monitoramento/export', [MonitoramentoController::class, 'export'])->name('monitoramento.export');

        Route::get('/agendamentos', [AgendamentoController::class, 'index'])->name('agendamentos.index');
        Route::post('/agendamentos', [AgendamentoController::class, 'store'])->name('agendamentos.store');
        Route::get('/agendamentos/create', [AgendamentoController::class, 'create'])->name('agendamentos.create');
        Route::get('/agendamentos/horarios/disponiveis', [AgendamentoController::class, 'horariosDisponiveis'])->name('agendamentos.horarios');
        Route::get('/agendamentos/{agendamento}', [AgendamentoController::class, 'show'])->name('agendamentos.show');
        Route::get('/agendamentos/{agendamento}/edit', [AgendamentoController::class, 'edit'])->name('agendamentos.edit');
        Route::put('/agendamentos/{agendamento}', [AgendamentoController::class, 'update'])->name('agendamentos.update');
        Route::delete('/agendamentos/{agendamento}', [AgendamentoController::class, 'destroy'])->name('agendamentos.destroy');
        Route::put('/agendamentos/{agendamento}/confirmar', [AgendamentoController::class, 'confirmar'])->name('agendamentos.confirmar');
        Route::put('/agendamentos/{agendamento}/realizar', [AgendamentoController::class, 'realizar'])->name('agendamentos.realizar');
        Route::put('/agendamentos/{agendamento}/cancelar', [AgendamentoController::class, 'cancelar'])->name('agendamentos.cancelar');

        Route::get('/bloqueios', [BloqueioController::class, 'index'])->name('bloqueios.index');
        Route::post('/bloqueios', [BloqueioController::class, 'store'])->name('bloqueios.store');
        Route::delete('/bloqueios/{bloqueio}', [BloqueioController::class, 'destroy'])->name('bloqueios.destroy');

        Route::get('/despesas', [DespesaController::class, 'index'])->name('despesas.index');
        Route::get('/despesas/create', [DespesaController::class, 'create'])->name('despesas.create');
        Route::post('/despesas', [DespesaController::class, 'store'])->name('despesas.store');
        Route::get('/despesas/{despesa}/edit', [DespesaController::class, 'edit'])->name('despesas.edit');
        Route::put('/despesas/{despesa}', [DespesaController::class, 'update'])->name('despesas.update');
        Route::delete('/despesas/{despesa}', [DespesaController::class, 'destroy'])->name('despesas.destroy');
        Route::patch('/despesas/{despesa}/toggle-pago', [DespesaController::class, 'togglePago'])->name('despesas.toggle-pago');

        Route::get('/caixa', [CaixaController::class, 'index'])->name('caixa.index');
        Route::get('/caixa/{caixa}', [CaixaController::class, 'show'])->name('caixa.show');
        Route::get('/caixa/{caixa}/edit', [CaixaController::class, 'edit'])->name('caixa.edit');
        Route::put('/caixa/{caixa}', [CaixaController::class, 'update'])->name('caixa.update');
        Route::post('/caixa/abrir', [CaixaController::class, 'abrir'])->name('caixa.abrir');
        Route::post('/caixa/{caixa}/fechar', [CaixaController::class, 'fechar'])->name('caixa.fechar');
        Route::post('/caixa/{caixa}/reabrir', [CaixaController::class, 'reabrir'])->name('caixa.reabrir');

        Route::get('/relatorios', [RelatorioController::class, 'index'])->name('relatorios.index');
        Route::get('/relatorios/faturamento', [RelatorioController::class, 'faturamento'])->name('relatorios.faturamento');
        Route::get('/relatorios/planos', [RelatorioController::class, 'planos'])->name('relatorios.planos');
        Route::get('/relatorios/previsao', [RelatorioController::class, 'previsao'])->name('relatorios.previsao');
        Route::get('/relatorios/servicos', [RelatorioController::class, 'servicos'])->name('relatorios.servicos');
        Route::get('/relatorios/faturamento/pdf', [RelatorioController::class, 'pdfFaturamento'])->name('relatorios.faturamento-pdf');

        Route::get('/configuracoes', [ConfiguracaoController::class, 'index'])->name('configuracoes.index');
        Route::post('/configuracoes', [ConfiguracaoController::class, 'update'])->name('configuracoes.update');

        Route::get('/avaliacoes', [AvaliacaoController::class, 'index'])->name('avaliacoes.index');
        Route::post('/avaliacoes/{avaliacao}/responder', [AvaliacaoController::class, 'responder'])->name('avaliacoes.responder');

        Route::resource('barbearias', BarbeariaController::class)->names([
            'index' => 'barbearias.index',
            'create' => 'barbearias.create',
            'store' => 'barbearias.store',
            'edit' => 'barbearias.edit',
            'update' => 'barbearias.update',
            'destroy' => 'barbearias.destroy',
        ]);

        Route::resource('users', UserController::class)->names([
            'index' => 'users.index',
            'create' => 'users.create',
            'store' => 'users.store',
            'show' => 'users.show',
            'edit' => 'users.edit',
            'update' => 'users.update',
            'destroy' => 'users.destroy',
        ]);

        Route::prefix('roles')->name('roles.')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::post('/', [RoleController::class, 'store'])->name('store');
            Route::get('/{role}/edit', [RoleController::class, 'edit'])->name('edit');
            Route::put('/{role}', [RoleController::class, 'update'])->name('update');
            Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
        });

        Route::resource('planos', PlanoController::class)->names([
            'index' => 'planos.index',
            'create' => 'planos.create',
            'store' => 'planos.store',
            'show' => 'planos.show',
            'edit' => 'planos.edit',
            'update' => 'planos.update',
            'destroy' => 'planos.destroy',
        ]);

        Route::prefix('clientes-planos')->name('clientes-planos.')->group(function () {
            Route::get('/', [ClientePlanoController::class, 'index'])->name('index');
            Route::post('/', [ClientePlanoController::class, 'store'])->name('store');
            Route::get('/dashboard', [ClientePlanoController::class, 'dashboard'])->name('dashboard');
            Route::get('/cliente/{cliente}/plano-info', [ClientePlanoController::class, 'clientePlanoInfo'])->name('cliente-plano-info');
            Route::get('/cliente/{cliente}/historico', [ClientePlanoController::class, 'historico'])->name('historico');
            Route::get('/{clientesPlano}/edit', [ClientePlanoController::class, 'edit'])->name('edit');
            Route::put('/{clientesPlano}', [ClientePlanoController::class, 'update'])->name('update');
            Route::post('/{clientesPlano}/renovar', [ClientePlanoController::class, 'renew'])->name('renew');
            Route::post('/{clientesPlano}/pagar', [ClientePlanoController::class, 'pagar'])->name('pagar');
            Route::get('/{clientesPlano}/ficha', [ClientePlanoController::class, 'ficha'])->name('ficha');
            Route::post('/{clientesPlano}/realizar-atendimento', [ClientePlanoController::class, 'realizarAtendimento'])->name('realizar-atendimento');
            Route::delete('/{clientesPlano}', [ClientePlanoController::class, 'destroy'])->name('destroy');
        });

        Route::resource('secretarias', SecretariaController::class)->names([
            'index' => 'secretarias.index',
            'create' => 'secretarias.create',
            'store' => 'secretarias.store',
            'edit' => 'secretarias.edit',
            'update' => 'secretarias.update',
            'destroy' => 'secretarias.destroy',
        ]);
        Route::patch('/secretarias/{secretaria}/toggle-ativo', [SecretariaController::class, 'toggleAtivo'])->name('secretarias.toggle-ativo');

        Route::get('/lembretes', [LembreteController::class, 'index'])->name('lembretes.index');
    });

    Route::get('/notificacoes', [NotificationController::class, 'index'])->name('notificacoes.index');
    Route::post('/notificacoes/marcar-todas', [NotificationController::class, 'marcarTodas'])->name('notificacoes.marcar-todas');
    Route::post('/notificacoes/{id}/marcar-lida', [NotificationController::class, 'marcarLida'])->name('notificacoes.marcar-lida');
});

// Legacy barber login (standalone)
Route::prefix('barbeiro')->name('barbeiro.')->group(function () {
    Route::get('/login', [BarberAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [BarberAuthController::class, 'login'])->name('login.store');
    Route::post('/logout', [BarberAuthController::class, 'logout'])->name('logout');

    Route::middleware(['auth:barbeiro'])->group(function () {
        Route::get('/dashboard', [BarberDashboardController::class, 'index'])->name('dashboard');
        Route::get('/agendamentos', [BarberAgendamentoController::class, 'index'])->name('agendamentos.index');
        Route::put('/agendamentos/{agendamento}/confirmar', [BarberAgendamentoController::class, 'confirmar'])->name('agendamentos.confirmar');
        Route::put('/agendamentos/{agendamento}/realizar', [BarberAgendamentoController::class, 'realizar'])->name('agendamentos.realizar');
        Route::put('/agendamentos/{agendamento}/cancelar', [BarberAgendamentoController::class, 'cancelar'])->name('agendamentos.cancelar');

        Route::get('/bloqueios', [BloqueioController::class, 'index'])->name('bloqueios.index');
        Route::post('/bloqueios', [BloqueioController::class, 'store'])->name('bloqueios.store');
        Route::delete('/bloqueios/{bloqueio}', [BloqueioController::class, 'destroy'])->name('bloqueios.destroy');

        Route::get('/produtos', [ProdutoController::class, 'index'])->name('produtos.index');
        Route::get('/vendas', [VendaController::class, 'index'])->name('vendas.index');
        Route::get('/vendas/create', [VendaController::class, 'create'])->name('vendas.create');
        Route::post('/vendas', [VendaController::class, 'store'])->name('vendas.store');
        Route::get('/vendas/{venda}/edit', [VendaController::class, 'edit'])->name('vendas.edit');
        Route::put('/vendas/{venda}', [VendaController::class, 'update'])->name('vendas.update');
        Route::delete('/vendas/{venda}', [VendaController::class, 'destroy'])->name('vendas.destroy');
    });
});

// =====================
// Tenant-specific Routes (multi-tenant) — must be AFTER fixed routes
// =====================
Route::prefix('{barbearia:slug}')->middleware(['tenant'])->name('tenant.')->group(function () {

    // -- Owner / Admin Login (User guard) --
    Route::get('/login', [TenantAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/entrar', [TenantAuthController::class, 'login'])->name('login.store');
    Route::post('/logout', [TenantAuthController::class, 'logout'])->name('logout');

    // -- Owner Admin Area (authenticated with web guard) --
    Route::middleware(['auth:web'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::resource('barbeiros', BarbeiroController::class)->names([
            'index' => 'barbeiros.index',
            'create' => 'barbeiros.create',
            'store' => 'barbeiros.store',
            'show' => 'barbeiros.show',
            'edit' => 'barbeiros.edit',
            'update' => 'barbeiros.update',
            'destroy' => 'barbeiros.destroy',
        ]);
        Route::post('/barbeiros/{barbeiro}/toggle', [BarbeiroController::class, 'toggleAtivo'])->name('barbeiros.toggle');

        Route::resource('servicos', ServicoController::class)->names([
            'index' => 'servicos.index',
            'create' => 'servicos.create',
            'store' => 'servicos.store',
            'show' => 'servicos.show',
            'edit' => 'servicos.edit',
            'update' => 'servicos.update',
            'destroy' => 'servicos.destroy',
        ]);
        Route::post('/servicos/{servico}/replicar', [ServicoController::class, 'replicar'])->name('servicos.replicar');

        Route::resource('produtos', ProdutoController::class)->names([
            'index' => 'produtos.index',
            'store' => 'produtos.store',
            'update' => 'produtos.update',
            'destroy' => 'produtos.destroy',
        ]);

        Route::get('/vendas', [VendaController::class, 'index'])->name('vendas.index');
        Route::get('/vendas/create', [VendaController::class, 'create'])->name('vendas.create');
        Route::post('/vendas', [VendaController::class, 'store'])->name('vendas.store');
        Route::get('/vendas/{venda}/edit', [VendaController::class, 'edit'])->name('vendas.edit');
        Route::put('/vendas/{venda}', [VendaController::class, 'update'])->name('vendas.update');
        Route::delete('/vendas/{venda}', [VendaController::class, 'destroy'])->name('vendas.destroy');

        Route::resource('clientes', ClienteController::class)->names([
            'index' => 'clientes.index',
            'create' => 'clientes.create',
            'store' => 'clientes.store',
            'show' => 'clientes.show',
            'edit' => 'clientes.edit',
            'update' => 'clientes.update',
            'destroy' => 'clientes.destroy',
        ]);
        Route::get('/clientes/search/ajax', [ClienteController::class, 'search'])->name('clientes.search');

        Route::get('/monitoramento', [MonitoramentoController::class, 'index'])->name('monitoramento.index');
        Route::get('/monitoramento/export', [MonitoramentoController::class, 'export'])->name('monitoramento.export');

        Route::get('/agendamentos', [AgendamentoController::class, 'index'])->name('agendamentos.index');
        Route::post('/agendamentos', [AgendamentoController::class, 'store'])->name('agendamentos.store');
        Route::get('/agendamentos/create', [AgendamentoController::class, 'create'])->name('agendamentos.create');
        Route::get('/agendamentos/horarios/disponiveis', [AgendamentoController::class, 'horariosDisponiveis'])->name('agendamentos.horarios');
        Route::get('/agendamentos/{agendamento}', [AgendamentoController::class, 'show'])->name('agendamentos.show');
        Route::get('/agendamentos/{agendamento}/edit', [AgendamentoController::class, 'edit'])->name('agendamentos.edit');
        Route::put('/agendamentos/{agendamento}', [AgendamentoController::class, 'update'])->name('agendamentos.update');
        Route::delete('/agendamentos/{agendamento}', [AgendamentoController::class, 'destroy'])->name('agendamentos.destroy');
        Route::put('/agendamentos/{agendamento}/confirmar', [AgendamentoController::class, 'confirmar'])->name('agendamentos.confirmar');
        Route::put('/agendamentos/{agendamento}/realizar', [AgendamentoController::class, 'realizar'])->name('agendamentos.realizar');
        Route::put('/agendamentos/{agendamento}/cancelar', [AgendamentoController::class, 'cancelar'])->name('agendamentos.cancelar');

        Route::get('/bloqueios', [BloqueioController::class, 'index'])->name('bloqueios.index');
        Route::post('/bloqueios', [BloqueioController::class, 'store'])->name('bloqueios.store');
        Route::delete('/bloqueios/{bloqueio}', [BloqueioController::class, 'destroy'])->name('bloqueios.destroy');

        Route::get('/despesas', [DespesaController::class, 'index'])->name('despesas.index');
        Route::get('/despesas/create', [DespesaController::class, 'create'])->name('despesas.create');
        Route::post('/despesas', [DespesaController::class, 'store'])->name('despesas.store');
        Route::get('/despesas/{despesa}/edit', [DespesaController::class, 'edit'])->name('despesas.edit');
        Route::put('/despesas/{despesa}', [DespesaController::class, 'update'])->name('despesas.update');
        Route::delete('/despesas/{despesa}', [DespesaController::class, 'destroy'])->name('despesas.destroy');
        Route::patch('/despesas/{despesa}/toggle-pago', [DespesaController::class, 'togglePago'])->name('despesas.toggle-pago');

        Route::get('/caixa', [CaixaController::class, 'index'])->name('caixa.index');
        Route::get('/caixa/{caixa}', [CaixaController::class, 'show'])->name('caixa.show');
        Route::get('/caixa/{caixa}/edit', [CaixaController::class, 'edit'])->name('caixa.edit');
        Route::put('/caixa/{caixa}', [CaixaController::class, 'update'])->name('caixa.update');
        Route::post('/caixa/abrir', [CaixaController::class, 'abrir'])->name('caixa.abrir');
        Route::post('/caixa/{caixa}/fechar', [CaixaController::class, 'fechar'])->name('caixa.fechar');
        Route::post('/caixa/{caixa}/reabrir', [CaixaController::class, 'reabrir'])->name('caixa.reabrir');

        Route::get('/relatorios', [RelatorioController::class, 'index'])->name('relatorios.index');
        Route::get('/relatorios/faturamento', [RelatorioController::class, 'faturamento'])->name('relatorios.faturamento');
        Route::get('/relatorios/planos', [RelatorioController::class, 'planos'])->name('relatorios.planos');
        Route::get('/relatorios/previsao', [RelatorioController::class, 'previsao'])->name('relatorios.previsao');
        Route::get('/relatorios/servicos', [RelatorioController::class, 'servicos'])->name('relatorios.servicos');
        Route::get('/relatorios/faturamento/pdf', [RelatorioController::class, 'pdfFaturamento'])->name('relatorios.faturamento-pdf');

        Route::get('/configuracoes', [ConfiguracaoController::class, 'index'])->name('configuracoes.index');
        Route::post('/configuracoes', [ConfiguracaoController::class, 'update'])->name('configuracoes.update');
        Route::get('/configuracoes/qr-code', [ConfiguracaoController::class, 'qrCode'])->name('configuracoes.qr-code');
        Route::post('/configuracoes/pair', [ConfiguracaoController::class, 'pairBot'])->name('configuracoes.pair');

        Route::get('/avaliacoes', [AvaliacaoController::class, 'index'])->name('avaliacoes.index');
        Route::post('/avaliacoes/{avaliacao}/responder', [AvaliacaoController::class, 'responder'])->name('avaliacoes.responder');

        Route::resource('users', UserController::class)->names([
            'index' => 'users.index',
            'create' => 'users.create',
            'store' => 'users.store',
            'show' => 'users.show',
            'edit' => 'users.edit',
            'update' => 'users.update',
            'destroy' => 'users.destroy',
        ]);

        Route::prefix('roles')->name('roles.')->group(function () {
            Route::get('/', [RoleController::class, 'index'])->name('index');
            Route::post('/', [RoleController::class, 'store'])->name('store');
            Route::get('/{role}/edit', [RoleController::class, 'edit'])->name('edit');
            Route::put('/{role}', [RoleController::class, 'update'])->name('update');
            Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
        });

        Route::resource('planos', PlanoController::class)->names([
            'index' => 'planos.index',
            'create' => 'planos.create',
            'store' => 'planos.store',
            'show' => 'planos.show',
            'edit' => 'planos.edit',
            'update' => 'planos.update',
            'destroy' => 'planos.destroy',
        ]);

        Route::prefix('clientes-planos')->name('clientes-planos.')->group(function () {
            Route::get('/', [ClientePlanoController::class, 'index'])->name('index');
            Route::post('/', [ClientePlanoController::class, 'store'])->name('store');
            Route::get('/dashboard', [ClientePlanoController::class, 'dashboard'])->name('dashboard');
            Route::get('/cliente/{cliente}/plano-info', [ClientePlanoController::class, 'clientePlanoInfo'])->name('cliente-plano-info');
            Route::get('/cliente/{cliente}/historico', [ClientePlanoController::class, 'historico'])->name('historico');
            Route::get('/{clientesPlano}/edit', [ClientePlanoController::class, 'edit'])->name('edit');
            Route::put('/{clientesPlano}', [ClientePlanoController::class, 'update'])->name('update');
            Route::post('/{clientesPlano}/renovar', [ClientePlanoController::class, 'renew'])->name('renew');
            Route::post('/{clientesPlano}/pagar', [ClientePlanoController::class, 'pagar'])->name('pagar');
            Route::get('/{clientesPlano}/ficha', [ClientePlanoController::class, 'ficha'])->name('ficha');
            Route::post('/{clientesPlano}/realizar-atendimento', [ClientePlanoController::class, 'realizarAtendimento'])->name('realizar-atendimento');
            Route::delete('/{clientesPlano}', [ClientePlanoController::class, 'destroy'])->name('destroy');
        });

        Route::resource('secretarias', SecretariaController::class)->names([
            'index' => 'secretarias.index',
            'create' => 'secretarias.create',
            'store' => 'secretarias.store',
            'edit' => 'secretarias.edit',
            'update' => 'secretarias.update',
            'destroy' => 'secretarias.destroy',
        ]);
        Route::patch('/secretarias/{secretaria}/toggle-ativo', [SecretariaController::class, 'toggleAtivo'])->name('secretarias.toggle-ativo');

        Route::get('/lembretes', [LembreteController::class, 'index'])->name('lembretes.index');

        // Notifications
        Route::get('/notificacoes', [NotificationController::class, 'index'])->name('notificacoes.index');
        Route::post('/notificacoes/marcar-todas', [NotificationController::class, 'marcarTodas'])->name('notificacoes.marcar-todas');
        Route::post('/notificacoes/{id}/marcar-lida', [NotificationController::class, 'marcarLida'])->name('notificacoes.marcar-lida');
    });

    // -- Barber Area --
    Route::prefix('barbeiro')->name('barbeiro.')->group(function () {
        Route::get('/login', [BarberAuthController::class, 'showTenantLoginForm'])->name('login');
        Route::post('/login', [BarberAuthController::class, 'login'])->name('login.store');
        Route::post('/logout', [BarberAuthController::class, 'logout'])->name('logout');

        Route::middleware(['auth:barbeiro'])->group(function () {
            Route::get('/dashboard', [BarberDashboardController::class, 'index'])->name('dashboard');
            Route::get('/agendamentos', [BarberAgendamentoController::class, 'index'])->name('agendamentos.index');
            Route::put('/agendamentos/{agendamento}/confirmar', [BarberAgendamentoController::class, 'confirmar'])->name('agendamentos.confirmar');
            Route::put('/agendamentos/{agendamento}/realizar', [BarberAgendamentoController::class, 'realizar'])->name('agendamentos.realizar');
            Route::put('/agendamentos/{agendamento}/cancelar', [BarberAgendamentoController::class, 'cancelar'])->name('agendamentos.cancelar');

            Route::get('/bloqueios', [BloqueioController::class, 'index'])->name('bloqueios.index');
            Route::post('/bloqueios', [BloqueioController::class, 'store'])->name('bloqueios.store');
            Route::delete('/bloqueios/{bloqueio}', [BloqueioController::class, 'destroy'])->name('bloqueios.destroy');

            Route::get('/produtos', [ProdutoController::class, 'index'])->name('produtos.index');
            Route::get('/vendas', [VendaController::class, 'index'])->name('vendas.index');
            Route::get('/vendas/create', [VendaController::class, 'create'])->name('vendas.create');
            Route::post('/vendas', [VendaController::class, 'store'])->name('vendas.store');
            Route::get('/vendas/{venda}/edit', [VendaController::class, 'edit'])->name('vendas.edit');
            Route::put('/vendas/{venda}', [VendaController::class, 'update'])->name('vendas.update');
            Route::delete('/vendas/{venda}', [VendaController::class, 'destroy'])->name('vendas.destroy');
        });
    });

    // -- Public Client Area --
    Route::prefix('site')->name('site.')->group(function () {
        Route::get('/login', [SiteAuthController::class, 'showTenantLoginForm'])->name('login');
        Route::post('/entrar', [SiteAuthController::class, 'login'])->name('login.store');
        Route::get('/agendar', \App\Livewire\Site\AgendarWizard::class)->name('agendar');
        Route::get('/meus-agendamentos', \App\Livewire\Site\MeusAgendamentos::class)->name('meus-agendamentos');
        Route::post('/logout', [SiteAuthController::class, 'logout'])->name('logout');
        Route::post('/push/subscribe', [\App\Http\Controllers\Api\PushSubscriptionController::class, 'store'])->name('push.subscribe');
        Route::delete('/push/unsubscribe', [\App\Http\Controllers\Api\PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
    });
});
