<?php

namespace App\Support\Bulk;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Action groupée décrite par des fonctions, pour les cas simples (changement
 * de statut, suppression) dont la règle vit déjà dans le modèle.
 */
class SimpleBulkAction extends BulkAction
{
    /**
     * @param  Closure(Model): ?string  $blocker
     * @param  Closure(Model, array, BulkResult): void  $apply
     * @param  array{0: string, 1: string}  $done  Messages au singulier / pluriel ({n} = nombre).
     * @param  array{0: string, 1: string}|null  $confirm  Libellés du bouton ({n} = nombre).
     */
    public function __construct(
        private readonly string $key,
        private readonly string $label,
        private readonly string $permission,
        private readonly Closure $blocker,
        private readonly Closure $apply,
        private readonly array $done,
        private readonly string $tone = 'secondary',
        private readonly ?array $confirm = null,
        private readonly int $max = 200,
    ) {}

    public function maxItems(): int
    {
        return $this->max;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function permission(): string
    {
        return $this->permission;
    }

    public function tone(): string
    {
        return $this->tone;
    }

    public function blocker(Model $model): ?string
    {
        return ($this->blocker)($model);
    }

    public function apply(Model $model, array $options, BulkResult $result): void
    {
        ($this->apply)($model, $options, $result);
    }

    public function confirmLabel(int $count, BulkList $list): string
    {
        if ($this->confirm === null) {
            return parent::confirmLabel($count, $list);
        }

        return str_replace('{n}', (string) $count, $this->confirm[$count > 1 ? 1 : 0]);
    }

    public function doneMessage(int $count, BulkList $list): string
    {
        return str_replace('{n}', (string) $count, $this->done[$count > 1 ? 1 : 0]);
    }
}
