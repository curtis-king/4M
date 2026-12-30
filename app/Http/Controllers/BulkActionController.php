<?php

namespace App\Http\Controllers;

use App\Support\Bulk\BulkAction;
use App\Support\Bulk\BulkList;
use App\Support\Bulk\BulkRegistry;
use App\Support\Bulk\BulkRunner;
use App\Support\Bulk\PrintBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Actions groupées des listes (doc/actions-groupees.md).
 */
class BulkActionController extends Controller
{
    public function __construct(private readonly BulkRunner $runner) {}

    public function preview(Request $request, string $list): JsonResponse
    {
        [$bulkList, $action] = $this->resolve($request, $list);
        $ids = $this->runner->resolveIds($bulkList, $this->selection($request), $action->maxItems());

        if (count($ids) > $action->maxItems()) {
            return response()->json([
                'error' => 'Sélection trop grande : '.$action->maxItems().' '.$bulkList->noun(2).' au maximum pour « '.$action->label().' ». Affinez le filtre.',
            ], 422);
        }

        $preview = $this->runner->preview($bulkList, $action, $ids);

        return response()->json($preview + [
            'confirm_label' => $action->confirmLabel($preview['ok'], $bulkList),
            'noun' => $bulkList->noun($preview['ok']),
            'feminine' => $bulkList->feminine(),
        ]);
    }

    public function run(Request $request, string $list): RedirectResponse
    {
        [$bulkList, $action] = $this->resolve($request, $list);
        $ids = $this->runner->resolveIds($bulkList, $this->selection($request), $action->maxItems());

        if ($ids === []) {
            return back()->with('error', 'Aucun élément sélectionné.');
        }

        if (count($ids) > $action->maxItems()) {
            return back()->with('error', 'Sélection trop grande : '.$action->maxItems().' éléments au maximum.');
        }

        $options = collect($action->options())
            ->mapWithKeys(fn ($o) => [$o['name'] => $request->boolean('options.'.$o['name'])])
            ->all();

        $result = $this->runner->run($bulkList, $action, $ids, $options);
        $done = count($result->processed);

        $redirect = back()->with('bulk_ignored', $result->ignored);

        if ($done === 0) {
            return $redirect->with('error', 'Aucun élément traité : tous ont été ignorés.');
        }

        $redirect->with('success', $action->doneMessage($done, $bulkList));

        if ($result->created !== [] && $list === 'visits' && $request->user()->can('view invoices')) {
            $redirect->with('bulk_links', [
                ['label' => 'Voir les factures créées', 'url' => route('invoices.index', ['ids' => implode(',', $result->created)])],
                ['label' => 'Préparer les factures assureurs / entreprises', 'url' => route('invoices.to-bill')],
            ]);
        }

        return $redirect;
    }

    public function export(Request $request, string $list): StreamedResponse
    {
        $bulkList = $this->list($request, $list);
        $columns = $bulkList->exportColumns($request->user());
        abort_if($columns === [], 404);

        $ids = $this->runner->resolveIds($bulkList, $this->selection($request), 2000);
        abort_if($ids === [], 422, 'Aucun élément sélectionné.');
        $ids = array_slice($ids, 0, 2000);

        return response()->streamDownload(function () use ($bulkList, $columns, $ids) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_keys($columns), ';');

            foreach (array_chunk($ids, 200) as $chunk) {
                $models = $bulkList->query()->with($bulkList->exportWith())->whereKey($chunk)->get();
                foreach ($models as $model) {
                    fputcsv($out, array_map(fn ($c) => $c($model), array_values($columns)), ';');
                }
            }

            fclose($out);
        }, $bulkList->exportFilename(), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Impression groupée : une page qui enchaîne les documents, chacun rendu
     * par sa vue d'impression unitaire, séparés par un saut de page.
     */
    public function print(Request $request, string $list): Response
    {
        $bulkList = $this->list($request, $list);
        $permission = $bulkList->printPermission();
        abort_unless($permission, 404);
        abort_unless($request->user()->can($permission), 403);

        $max = $bulkList->printMax();
        $ids = $this->runner->resolveIds($bulkList, $this->selection($request), $max);
        abort_if($ids === [], 422, 'Aucun élément sélectionné.');
        abort_if(count($ids) > $max, 422, 'Sélection trop grande : '.$max.' documents au maximum par impression.');

        $documents = $bulkList->query()->whereKey($ids)->get()
            ->sortBy(fn ($model) => array_search($model->getKey(), $ids, true))
            ->map(fn ($model) => $bulkList->printHtml($model, $request))
            ->all();

        return response(PrintBatch::combine($documents, (bool) $request->boolean('auto', true)));
    }

    private function list(Request $request, string $key): BulkList
    {
        $list = BulkRegistry::get($key);
        abort_unless($list, 404);
        abort_unless($request->user()->can($list->viewPermission()), 403);

        return $list;
    }

    /** @return array{0: BulkList, 1: BulkAction} */
    private function resolve(Request $request, string $key): array
    {
        $list = $this->list($request, $key);
        $request->validate([
            'action' => ['required', 'string', 'max:40'],
            'mode' => ['required', 'in:ids,filter'],
            'ids' => ['array'],
            'ids.*' => ['integer'],
            'filters' => ['array'],
        ]);

        $action = $list->action((string) $request->input('action'));
        abort_unless($action, 404);
        abort_unless($action->allowedFor($request->user()), 403);

        return [$list, $action];
    }

    private function selection(Request $request): array
    {
        return [
            'mode' => $request->input('mode', 'ids'),
            'ids' => (array) $request->input('ids', []),
            'filters' => (array) $request->input('filters', []),
        ];
    }
}
