<?php

namespace App\Services;

use App\Enums\Sphere;
use App\Models\AdminNotification;
use Throwable;

/**
 * Notificação no sininho do usuário quando ele recebe uma cobrança (automática de atraso,
 * pelo app ou pelo botão "Cobrar" da web). Uma por prestação por dia, para não repetir
 * a cada item, reenvio ou clique.
 */
class ReminderBellService
{
    public const TITLE_OVERDUE = 'Cobrança de atraso';
    public const TITLE_PENDING = 'Lembrete de pendência';

    public function __construct(private readonly PendingByUserService $pending)
    {
    }

    /**
     * @param list<int> $itemNumbers Itens cobrados (vazio = pendências em geral)
     * @return bool true se criou a notificação (false se já havia uma hoje ou se falhou)
     */
    public function notify(
        int $userId,
        int $accountabilityId,
        string $accountabilityTitle,
        array $itemNumbers,
        bool $overdue,
        ?string $deadline,
        ?string $actorName = null
    ): bool {
        $title = $overdue ? self::TITLE_OVERDUE : self::TITLE_PENDING;

        try {
            $alreadyToday = AdminNotification::where('user_id', $userId)
                ->where('accountability_id', $accountabilityId)
                ->where('title', $title)
                ->where('created_at', '>=', now()->startOfDay()->format('Y-m-d H:i:s'))
                ->exists();
            if ($alreadyToday) {
                return false;
            }

            AdminNotification::create([
                'user_id'           => $userId,
                'accountability_id' => $accountabilityId,
                'actor_name'        => $actorName,
                'title'             => $title,
                'message'           => $this->message($accountabilityTitle, $itemNumbers, $overdue, $deadline),
                'is_read'           => false,
                'created_at'        => now()->format('Y-m-d H:i:s'),
            ]);

            return true;
        } catch (Throwable $e) {
            // A cobrança em si (WhatsApp) não pode falhar por causa do sininho
            report($e);

            return false;
        }
    }

    /**
     * Uma notificação por prestação com pendências do usuário na esfera (cobrança geral de "Pendências por Pessoa").
     *
     * @return int Quantidade de notificações criadas
     */
    public function notifyAllPending(int $userId, Sphere $sphere, ?string $actorName = null): int
    {
        $row = collect($this->pending->build($sphere))->first(fn ($r) => (int) $r['user']['id'] === $userId);
        if ($row === null) {
            return 0;
        }

        $created = 0;
        foreach (collect($row['items'])->groupBy('accountability_id') as $accId => $items) {
            $first   = $items->first();
            $created += (int) $this->notify(
                $userId,
                (int) $accId,
                (string) $first['accountability_title'],
                $items->pluck('item_number')->map(fn ($n) => (int) $n)->all(),
                (bool) $first['overdue'],
                $first['deadline'],
                $actorName
            );
        }

        return $created;
    }

    /**
     * @param list<int> $itemNumbers
     */
    private function message(string $accTitle, array $itemNumbers, bool $overdue, ?string $deadline): string
    {
        $itemNumbers = array_values(array_unique($itemNumbers));
        sort($itemNumbers);
        $labels = array_map(fn (int $n) => str_pad((string) $n, 2, '0', STR_PAD_LEFT), $itemNumbers);

        $what = match (count($labels)) {
            0       => 'Você tem itens pendentes',
            1       => 'O Item ' . $labels[0] . ' está pendente',
            default => 'Os itens ' . implode(', ', $labels) . ' estão pendentes',
        };

        $when = $deadline
            ? ($overdue ? " — prazo vencido em {$deadline}" : " — prazo até {$deadline}")
            : '';

        return "{$what} em \"{$accTitle}\"{$when}. Anexe e envie os documentos.";
    }
}
