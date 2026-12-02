<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barbearia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index()
    {
        $user = Auth::guard('web')->user() ?? Auth::guard('barbeiro')->user();
        $notificacoes = $user->notifications()->latest()->limit(10)->get()->map(function ($n) {
            $data = $n->data;
            return [
                'id' => $n->id,
                'title' => $data['title'] ?? 'Notificação',
                'message' => $data['message'] ?? '',
                'url' => $data['url'] ?? '#',
                'icon' => $data['icon'] ?? 'fas fa-info-circle',
                'color' => $data['color'] ?? '#6c757d',
                'ago' => $n->created_at->diffForHumans(),
                'lida' => !is_null($n->read_at),
                'created_at' => $n->created_at->toIso8601String(),
                'agendamento_id' => $data['agendamento_id'] ?? null,
                'cliente_nome' => $data['cliente_nome'] ?? null,
                'cliente_telefone' => $data['cliente_telefone'] ?? null,
                'barbeiro_nome' => $data['barbeiro_nome'] ?? null,
                'data' => $data['data'] ?? null,
                'hora_inicio' => $data['hora_inicio'] ?? null,
                'hora_fim' => $data['hora_fim'] ?? null,
                'servicos' => $data['servicos'] ?? null,
                'total' => $data['total'] ?? null,
                'status' => $data['status'] ?? null,
            ];
        });

        return response()->json([
            'nao_lidas' => $user->unreadNotifications->count(),
            'notificacoes' => $notificacoes,
        ]);
    }

    public function marcarTodas()
    {
        $user = Auth::guard('web')->user() ?? Auth::guard('barbeiro')->user();
        $user->unreadNotifications->markAsRead();
        return redirect()->back();
    }

    public function marcarLida(?Barbearia $barbearia = null, $id = null)
    {
        abort_if(!$id, 404);
        $user = Auth::guard('web')->user() ?? Auth::guard('barbeiro')->user();
        $notification = $user->notifications()->findOrFail($id);
        $notification->markAsRead();
        return response()->json(['success' => true]);
    }
}
