<?php

namespace App\DTOs\AuditHistory;

/**
 * Trilha completa de auditoria de uma prestação (página /history/{id}).
 */
final readonly class AccountabilityAuditTrailDTO
{
    /**
     * @param list<AuditEntryDTO> $entries Do mais recente ao mais antigo.
     */
    public function __construct(
        public int $accountabilityId,
        public string $title,
        public bool $deleted,
        public array $entries,
    ) {}
}
