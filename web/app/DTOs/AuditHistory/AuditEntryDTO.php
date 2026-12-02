<?php

namespace App\DTOs\AuditHistory;

use App\Models\AccountabilityHistory;
use DateTimeInterface;

/**
 * Um registro da trilha de auditoria, já com o nome de quem fez a ação.
 */
final readonly class AuditEntryDTO
{
    /** Categorias usadas no filtro "Tipo de ação" do histórico (derivadas do texto registrado). */
    public const CATEGORIES = [
        'criacao'  => 'Criação',
        'edicao'   => 'Edição / status',
        'anexo'    => 'Anexos',
        'envio'    => 'Envio para análise',
        'analise'  => 'Análise / revisão',
        'cobranca' => 'Cobrança WhatsApp',
        'exclusao' => 'Exclusão',
        'outros'   => 'Outros',
    ];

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

    /**
     * Classifica a ação em uma das chaves de CATEGORIES a partir do texto livre gravado no log.
     */
    public function category(): string
    {
        $text = mb_strtolower($this->action);

        return match (true) {
            str_contains($text, 'whatsapp') || str_contains($text, 'cobrança') => 'cobranca',
            str_contains($text, 'excluída')                                     => 'exclusao',
            str_contains($text, 'criada')                                       => 'criacao',
            str_contains($text, 'anexou') || str_contains($text, 'removeu anexo') => 'anexo',
            str_starts_with($text, 'enviou')                                    => 'envio',
            str_contains($text, 'rejeitou') || str_contains($text, 'confirmou')
                || str_contains($text, 'alterou situação') || str_contains($text, 'análise inteligente') => 'analise',
            str_contains($text, 'atualizou') || str_contains($text, 'pausou')
                || str_contains($text, 'reativou')                              => 'edicao',
            default                                                             => 'outros',
        };
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category()];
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
