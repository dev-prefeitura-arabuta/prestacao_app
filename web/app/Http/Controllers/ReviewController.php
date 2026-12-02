<?php

namespace App\Http\Controllers;

use App\Support\Role;
use App\Services\ItemReviewService;
use App\Services\PendingByUserService;
use App\Services\ReminderBellService;
use App\Support\ActiveSphere;
use App\Support\Phone;

/**
 * Telas de apoio ao administrador: fila "Para avaliar" e painel de pendências por pessoa.
 */
class ReviewController extends Controller
{
    public function queue(ItemReviewService $review)
    {
        return view('review.queue', $this->layoutData() + [
            'queue' => $review->reviewQueue(ActiveSphere::current()),
        ]);
    }

    public function pendingByUser(PendingByUserService $pending)
    {
        $rows = $pending->build(ActiveSphere::current());

        // Link de cobrança no WhatsApp (abre o app/WhatsApp Web com a mensagem pronta)
        foreach ($rows as &$row) {
            $row['wa_url'] = null;
            $digits        = Phone::toInternational($row['user']['whatsapp']);
            if ($digits !== null) {
                $row['wa_url'] = 'https://wa.me/' . $digits . '?text=' . rawurlencode($pending->reminderText($row));
            }
        }
        unset($row);

        return view('review.pending_by_user', $this->layoutData() + [
            'rows' => $rows,
        ]);
    }

    /**
     * POST /pendencias/{userId}/cobrar — chamado pelo botão "Cobrar" (que abre o WhatsApp do admin):
     * avisa a pessoa também no sininho, uma vez por prestação pendente por dia.
     */
    public function notifyReminder(int $userId, ReminderBellService $bell)
    {
        $created = $bell->notifyAllPending($userId, ActiveSphere::current(), (string) session('user_name'));

        return response()->json(['success' => true, 'created' => $created]);
    }

    private function layoutData(): array
    {
        return [
            'userName'  => session('user_name'),
            'username'  => session('username'),
            'userEmail' => session('user_email'),
            'userRole'  => Role::effectiveFromSession(),
        ];
    }
}
