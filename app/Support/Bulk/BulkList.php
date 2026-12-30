<?php

namespace App\Support\Bulk;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Liste qui accepte la sélection multiple : sa requête filtrée (identique à
 * l'écran), ses actions groupées et ses colonnes d'export.
 */
abstract class BulkList
{
    abstract public function key(): string;

    /** Permission de consultation de la liste. */
    abstract public function viewPermission(): string;

    /** Nom au singulier et au pluriel, ex. « visite » / « visites ». */
    abstract public function nouns(): array;

    abstract public function query(): Builder;

    /** Applique les filtres de l'écran (mêmes clés que la requête GET de la liste). */
    abstract public function applyFilters(Builder $query, array $filters): Builder;

    /** @return array<int, string> Clés de filtre reconnues. */
    abstract public function filterKeys(): array;

    /** Libellé court d'un élément dans les comptes rendus. */
    abstract public function label(Model $model): string;

    /** @return array<int, BulkAction> */
    abstract public function actions(): array;

    /**
     * Colonnes d'export CSV : en-tête => fn(Model): scalar.
     *
     * @return array<string, callable>
     */
    public function exportColumns(User $user): array
    {
        return [];
    }

    /** Permission d'impression groupée, ou null si la liste ne s'imprime pas. */
    public function printPermission(): ?string
    {
        return null;
    }

    public function printMax(): int
    {
        return 50;
    }

    /** Document HTML complet d'un élément (vue d'impression unitaire). */
    public function printHtml(Model $model, Request $request): string
    {
        throw new \LogicException('Impression non prévue pour la liste '.$this->key());
    }

    public function exportWith(): array
    {
        return [];
    }

    public function exportFilename(): string
    {
        return $this->key().'-'.now()->format('Ymd-His').'.csv';
    }

    /** Accord des comptes rendus (« traitées » ou « traités »). */
    public function feminine(): bool
    {
        return false;
    }

    public function noun(int $count): string
    {
        return $count > 1 ? $this->nouns()[1] : $this->nouns()[0];
    }

    public function action(string $key): ?BulkAction
    {
        foreach ($this->actions() as $action) {
            if ($action->key() === $key) {
                return $action;
            }
        }

        return null;
    }

    /** @return array<int, array<string, mixed>> Actions visibles pour cet utilisateur. */
    public function actionsFor(User $user): array
    {
        $actions = collect($this->actions())
            ->filter(fn (BulkAction $a) => $a->allowedFor($user))
            ->map(fn (BulkAction $a) => $a->toArray($this))
            ->values()
            ->all();

        if ($this->printPermission() && $user->can($this->printPermission())) {
            $actions[] = ['key' => 'print', 'label' => 'Imprimer', 'tone' => 'secondary', 'direct' => true, 'max' => $this->printMax(), 'options' => [],
                'url' => route('bulk.print', $this->key()), 'target' => '_blank'];
        }

        if ($this->exportColumns($user) !== []) {
            $actions[] = ['key' => 'export', 'label' => 'Exporter (CSV)', 'tone' => 'secondary', 'direct' => true, 'max' => 2000, 'options' => [],
                'url' => route('bulk.export', $this->key())];
        }

        return $actions;
    }

    /** Filtres de la requête courante, limités aux clés reconnues. */
    public function currentFilters(array $input): array
    {
        return collect($input)
            ->only($this->filterKeys())
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->map(fn ($v) => (string) $v)
            ->all();
    }
}
