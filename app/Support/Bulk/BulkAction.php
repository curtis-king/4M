<?php

namespace App\Support\Bulk;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Action applicable à plusieurs éléments d'une liste (doc/actions-groupees.md).
 *
 * Une action groupée répète l'action unitaire : mêmes droits, mêmes règles.
 * blocker() renvoie la raison pour laquelle un élément est ignoré, ou null.
 */
abstract class BulkAction
{
    abstract public function key(): string;

    abstract public function label(): string;

    /** Permission exigée, identique à celle de l'action unitaire. */
    abstract public function permission(): string;

    /** Raison du refus pour cet élément, ou null s'il peut être traité. */
    abstract public function blocker(Model $model): ?string;

    /** Applique l'action à un élément (appelé dans une transaction, élément verrouillé). */
    abstract public function apply(Model $model, array $options, BulkResult $result): void;

    /** primary | secondary | danger */
    public function tone(): string
    {
        return 'secondary';
    }

    /** Libellé du bouton de confirmation, ex. « Facturer 12 visites ». */
    public function confirmLabel(int $count, BulkList $list): string
    {
        return $this->label().' '.$count.' '.$list->noun($count);
    }

    /** Message de compte rendu. */
    abstract public function doneMessage(int $count, BulkList $list): string;

    /** Plafond d'éléments par exécution. */
    public function maxItems(): int
    {
        return 200;
    }

    /**
     * Options proposées dans la fenêtre de confirmation (cases à cocher).
     *
     * @return array<int, array{name: string, label: string, default: bool}>
     */
    public function options(): array
    {
        return [];
    }

    /** Relations à charger avant blocker() / apply(). */
    public function with(): array
    {
        return [];
    }

    public function allowedFor(User $user): bool
    {
        return $user->can($this->permission());
    }

    /** @return array<string, mixed> */
    public function toArray(BulkList $list): array
    {
        return [
            'key' => $this->key(),
            'label' => $this->label(),
            'tone' => $this->tone(),
            'direct' => false,
            'max' => $this->maxItems(),
            'options' => $this->options(),
        ];
    }
}
