<?php

namespace App\Support\Bulk;

use App\Support\Audit;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Résout une sélection (identifiants ou filtre de la liste) puis prévisualise
 * ou exécute une action, élément par élément : un refus n'arrête pas les autres.
 */
class BulkRunner
{
    /**
     * Identifiants sélectionnés : soit la liste cochée, soit tout le filtre.
     *
     * @return array<int, int>
     */
    public function resolveIds(BulkList $list, array $selection, int $max): array
    {
        $query = $list->query();

        if (($selection['mode'] ?? 'ids') === 'filter') {
            $list->applyFilters($query, $list->currentFilters($selection['filters'] ?? []));
        } else {
            $ids = collect($selection['ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->all();

            if ($ids === []) {
                return [];
            }

            $query->whereKey($ids);
        }

        $model = $query->getModel();

        // Un élément de plus que le plafond suffit à détecter le dépassement.
        return $query->orderBy($model->getQualifiedKeyName())
            ->limit($max + 1)
            ->pluck($model->getQualifiedKeyName())
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array{total: int, ok: int, ignored: array<int, array{label: string, reason: string}>} */
    public function preview(BulkList $list, BulkAction $action, array $ids): array
    {
        $ignored = [];
        $ok = 0;

        foreach ($this->load($list, $action, $ids) as $model) {
            $reason = $action->blocker($model);

            if ($reason === null) {
                $ok++;
            } else {
                $ignored[] = ['label' => $list->label($model), 'reason' => $reason];
            }
        }

        return ['total' => count($ids), 'ok' => $ok, 'ignored' => $ignored];
    }

    public function run(BulkList $list, BulkAction $action, array $ids, array $options): BulkResult
    {
        $result = new BulkResult;
        $modelClass = get_class($list->query()->getModel());

        foreach ($ids as $id) {
            $label = '#'.$id;

            try {
                DB::transaction(function () use ($modelClass, $id, $list, $action, $options, $result, &$label) {
                    $model = $modelClass::with($action->with())->whereKey($id)->lockForUpdate()->first();

                    if (! $model) {
                        throw new InvalidArgumentException('introuvable (déjà supprimé ?)');
                    }

                    $label = $list->label($model);
                    $reason = $action->blocker($model);

                    if ($reason !== null) {
                        throw new InvalidArgumentException($reason);
                    }

                    $action->apply($model, $options, $result);
                    $result->processed[] = $id;
                });
            } catch (InvalidArgumentException|DomainException $e) {
                $result->ignore($label, $e->getMessage());
            } catch (Throwable $e) {
                report($e);
                $result->ignore($label, 'erreur inattendue, voir le journal technique');
            }
        }

        Audit::log('action', null, [
            'action_groupee' => $action->key(),
            'liste' => $list->key(),
            'traites' => count($result->processed),
            'ignores' => count($result->ignored),
            'elements' => $result->processed,
        ], 'Action groupée : '.$action->label().' ('.count($result->processed).' '.$list->noun(count($result->processed)).')');

        return $result;
    }

    private function load(BulkList $list, BulkAction $action, array $ids): Collection
    {
        return $list->query()->with($action->with())->whereKey($ids)->get();
    }
}
