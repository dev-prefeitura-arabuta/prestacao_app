<?php

namespace App\DTOs\AuditHistory;

use App\Models\AccountabilityHistory;
use DateTimeInterface;

/**
 * Um registro da trilha de auditoria, já com o nome de quem fez a ação.
 */
final readonly class AuditEntryDTO
{
    public function __construct(
        public int $id,
        public string $userName,
        public string $action,
        public ?DateTimeInterface $createdAt,
    ) {}

    public static function fromModel(AccountabilityHistory $row): self
    {
        return new self(
            id: (int) $row->id,
            userName: self::resolveUserName($row),
            action: (string) ($row->status ?? ''),
            createdAt: $row->created_at,
        );
    }

    private static function resolveUserName(AccountabilityHistory $row): string
    {
        if ($row->user !== null) {
            return (string) $row->user->name;
        }

        $userId = (int) $row->user_id;

        return $userId === AccountabilityHistory::SYSTEM_USER_ID ? 'Sistema (automático)' : 'Usuário #' . $userId;
    }
}
