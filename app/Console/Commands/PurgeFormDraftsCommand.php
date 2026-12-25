<?php

namespace App\Console\Commands;

use App\Services\FormDraftService;
use Illuminate\Console\Command;

class PurgeFormDraftsCommand extends Command
{
    protected $signature = 'form-drafts:purge';

    protected $description = 'Supprime les brouillons de formulaire expirés (rétention de 7 jours).';

    public function handle(FormDraftService $drafts): int
    {
        $deleted = $drafts->purge();

        $this->info(sprintf('Brouillons expirés supprimés : %d.', $deleted));

        return self::SUCCESS;
    }
}
