<?php

namespace App\Services;

use App\DTOs\AuditHistory\AccountabilityAuditSummaryDTO;
use App\DTOs\AuditHistory\AccountabilityAuditTrailDTO;
use App\DTOs\AuditHistory\AuditEntryDTO;
use App\Enums\Sphere;
use App\Models\Accountability;
use App\Models\AccountabilityHistory;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consulta do histórico de auditoria agrupado por prestação de contas.
 */
class AuditHistoryService
{
    /**
     * Uma linha por prestação da esfera que possui registros, da atividade mais recente para a mais antiga.
     *
     * @return list<AccountabilityAuditSummaryDTO>
     */
    public function summaries(Sphere $sphere): array
    {
        // Agregação por prestação: total de registros e o id do registro mais recente.
        $groups = AccountabilityHistory::query()
            ->selectRaw('accountability_id, COUNT(*) AS total, MAX(id) AS last_id')
            ->whereIn('accountability_id', Accountability::withTrashed()->ofSphere($sphere)->select('id'))
            ->groupBy('accountability_id')
            ->orderByDesc('last_id')
            ->get();

        if ($groups->isEmpty()) {
            return [];
        }

        $lastEntries = $this->withRelations(AccountabilityHistory::query())
            ->whereIn('id', $groups->pluck('last_id'))
            ->get()
            ->keyBy('id');

        $accountabilities = Accountability::withTrashed()
            ->whereIn('id', $groups->pluck('accountability_id'))
            ->get(['id', 'title', 'deleted_at'])
            ->keyBy('id');

        return $groups->map(function ($group) use ($lastEntries, $accountabilities): AccountabilityAuditSummaryDTO {
            $accId = (int) $group->accountability_id;
            $acc   = $accountabilities->get($accId);
            $last  = $lastEntries->get((int) $group->last_id);

            return new AccountabilityAuditSummaryDTO(
                accountabilityId: $accId,
                title: $this->titleOf($acc, $accId),
                deleted: $acc === null || $acc->trashed(),
                totalEntries: (int) $group->total,
                lastEntry: $last ? AuditEntryDTO::fromModel($last) : null,
            );
        })->values()->all();
    }

    /**
     * Trilha completa de uma prestação. Retorna null quando a prestação não existe
     * (nem excluída) e também não possui nenhum registro de auditoria.
     */
    public function trailFor(int $accountabilityId): ?AccountabilityAuditTrailDTO
    {
        $acc = Accountability::withTrashed()->find($accountabilityId, ['id', 'title', 'deleted_at']);

        $entries = $this->withRelations(AccountabilityHistory::query())
            ->where('accountability_id', $accountabilityId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (AccountabilityHistory $row) => AuditEntryDTO::fromModel($row))
            ->values()
            ->all();

        if ($acc === null && $entries === []) {
            return null;
        }

        return new AccountabilityAuditTrailDTO(
            accountabilityId: $accountabilityId,
            title: $this->titleOf($acc, $accountabilityId),
            deleted: $acc === null || $acc->trashed(),
            entries: $entries,
        );
    }

    private function withRelations(Builder $query): Builder
    {
        return $query->with('user:id,name');
    }

    private function titleOf(?Accountability $acc, int $accountabilityId): string
    {
        $title = trim((string) ($acc?->title ?? ''));

        return $title !== '' ? $title : 'Prestação #' . $accountabilityId;
    }
}
