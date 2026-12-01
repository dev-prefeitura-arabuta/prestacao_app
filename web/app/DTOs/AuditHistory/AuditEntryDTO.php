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
            userName: $row->user?->name ?? ('Usuário #' . (int) $row->user_id),
            action: (string) ($row->status ?? ''),
            createdAt: $row->created_at,
        );
    }
}
