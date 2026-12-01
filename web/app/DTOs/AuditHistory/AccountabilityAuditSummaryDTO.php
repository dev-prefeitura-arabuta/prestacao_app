<?php

namespace App\DTOs\AuditHistory;

/**
 * Resumo da trilha de auditoria de uma prestação (linha da listagem em /history).
 */
final readonly class AccountabilityAuditSummaryDTO
{
    public function __construct(
        public int $accountabilityId,
        public string $title,
        public bool $deleted,
        public int $totalEntries,
        public ?AuditEntryDTO $lastEntry,
    ) {}
}
