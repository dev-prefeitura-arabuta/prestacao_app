<?php

namespace App\Support;

use App\Enums\Sphere;
use App\Exceptions\ActionException;
use App\Models\Accountability;
use App\Models\User;
use App\Models\UserAccountabilityPermission;

/**
 * Quem está executando a ação — independente do canal (sessão Web ou token da API mobile).
 */
final class Actor
{
    /** @var array<string, list<int>> Itens permitidos, por esfera (memoizado). */
    private array $allowedItems = [];

    /**
     * @param bool $isAdmin  Enxerga tudo como administrador (inclui o Visualizador).
     * @param bool $readOnly Visualizador: não pode alterar nada.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $isAdmin,
        public readonly bool $readOnly = false,
    ) {
    }

    public static function fromSession(): self
    {
        $role = Role::fromSession();

        return new self(
            (int) session('user_id'),
            (string) (session('user_name') ?? 'Usuário'),
            Role::seesAll($role),
            Role::isReadOnly($role)
        );
    }

    public static function fromUser(User $user): self
    {
        $role = Role::normalize($user->role ?? null);

        return new self((int) $user->id, (string) $user->name, Role::seesAll($role), Role::isReadOnly($role));
    }

    /**
     * Itens da esfera em que o usuário pode atuar. Administradores podem atuar em todos.
     *
     * @return list<int>
     */
    public function allowedItems(Sphere $sphere): array
    {
        return $this->allowedItems[$sphere->value] ??= $this->isAdmin
            ? array_map('intval', array_keys(Accountability::getItems($sphere)))
            : UserAccountabilityPermission::getAllowedItemsForUser($this->id, $sphere);
    }

    /**
     * Barreira extra para o Visualizador nos services que gravam (a principal é o middleware 'readonly').
     *
     * @throws ActionException
     */
    public function assertCanWrite(): void
    {
        if ($this->readOnly) {
            throw ActionException::forbidden('Seu acesso é somente para visualização.');
        }
    }

    public function canAccessItem(int $itemNumber, Sphere $sphere): bool
    {
        return $this->isAdmin || in_array($itemNumber, $this->allowedItems($sphere), true);
    }
}
