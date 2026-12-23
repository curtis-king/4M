<?php

namespace App\Services;

use App\Models\FormDraft;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class FormDraftService
{
    public function __construct(private readonly FormDraftRegistry $registry) {}

    public function registry(): FormDraftRegistry
    {
        return $this->registry;
    }

    /**
     * Métadonnées légères pour la vue (sans déchiffrer le payload).
     *
     * @return array{saved_at: string, expires_at: string}|null
     */
    public function metaFor(User $user, string $formKey): ?array
    {
        if (! $this->registry->isKnownKey($formKey)) {
            return null;
        }

        $draft = FormDraft::query()
            ->where('user_id', $user->id)
            ->where('form_key', $formKey)
            ->active()
            ->first();

        if ($draft === null) {
            return null;
        }

        return [
            'saved_at' => $draft->updated_at?->toIso8601String(),
            'expires_at' => $draft->expires_at?->toIso8601String(),
        ];
    }

    /**
     * Charge le brouillon actif de l'utilisateur pour une clé.
     *
     * @return array{form_key: string, payload: array<string, mixed>, saved_at: string, expires_at: string}
     */
    public function get(User $user, string $formKey): array
    {
        try {
            $this->registry->assertAllowed($user, $formKey);
        } catch (FormDraftException $e) {
            if ($e->status === 409) {
                FormDraft::query()
                    ->where('user_id', $user->id)
                    ->where('form_key', $formKey)
                    ->delete();
            }

            throw $e;
        }

        $this->purgeExpiredForKey($user, $formKey);

        $draft = FormDraft::query()
            ->where('user_id', $user->id)
            ->where('form_key', $formKey)
            ->active()
            ->first();

        if ($draft === null) {
            throw new FormDraftException(404, 'Aucun brouillon.');
        }

        try {
            $payload = $draft->payload;
        } catch (DecryptException) {
            $draft->delete();

            throw new FormDraftException(404, 'Aucun brouillon.');
        }

        return [
            'form_key' => $draft->form_key,
            'payload' => is_array($payload) ? $payload : [],
            'saved_at' => $draft->updated_at?->toIso8601String(),
            'expires_at' => $draft->expires_at?->toIso8601String(),
        ];
    }

    /**
     * Crée ou met à jour le brouillon de l'utilisateur pour une clé.
     *
     * @param  array<string, mixed>  $payload
     * @return array{form_key: string, saved_at: string, expires_at: string}
     */
    public function save(User $user, string $formKey, array $payload): array
    {
        $this->registry->assertAllowed($user, $formKey);

        $encoded = json_encode($payload);
        if ($encoded === false) {
            throw new FormDraftException(422, 'Le brouillon est invalide.');
        }

        $maxBytes = (int) config('form-drafts.max_payload_bytes', 524288);
        if (strlen($encoded) > $maxBytes) {
            throw new FormDraftException(422, 'Le brouillon dépasse la taille maximale autorisée.');
        }

        $retentionDays = (int) config('form-drafts.retention_days', 7);
        $maxPerUser = (int) config('form-drafts.max_per_user', 100);

        $draft = DB::transaction(function () use ($user, $formKey, $payload, $retentionDays, $maxPerUser) {
            FormDraft::query()
                ->where('user_id', $user->id)
                ->where('expires_at', '<=', now())
                ->delete();

            $draft = FormDraft::query()->firstOrNew([
                'user_id' => $user->id,
                'form_key' => $formKey,
            ]);

            $draft->payload = $payload;
            $draft->expires_at = now()->addDays($retentionDays);
            $draft->save();

            $excess = FormDraft::query()
                ->where('user_id', $user->id)
                ->active()
                ->count() - $maxPerUser;

            if ($excess > 0) {
                $oldestIds = FormDraft::query()
                    ->where('user_id', $user->id)
                    ->active()
                    ->orderBy('updated_at')
                    ->orderBy('id')
                    ->limit($excess)
                    ->pluck('id');

                FormDraft::query()->whereIn('id', $oldestIds)->delete();
            }

            return $draft;
        });

        return [
            'form_key' => $draft->form_key,
            'saved_at' => $draft->updated_at?->toIso8601String(),
            'expires_at' => $draft->expires_at?->toIso8601String(),
        ];
    }

    public function delete(User $user, string $formKey): void
    {
        $this->registry->assertAllowed($user, $formKey, requireModifiable: false);

        FormDraft::query()
            ->where('user_id', $user->id)
            ->where('form_key', $formKey)
            ->delete();
    }

    /**
     * Suppression après une soumission réussie. Ne fait jamais échouer la
     * requête métier : un échec est journalisé avec la clé (sans payload).
     */
    public function deleteFor(?User $user, string $formKey): void
    {
        if ($user === null || ! $this->registry->isKnownKey($formKey)) {
            return;
        }

        try {
            FormDraft::query()
                ->where('user_id', $user->id)
                ->where('form_key', $formKey)
                ->delete();
        } catch (Throwable $e) {
            Log::warning('Suppression du brouillon de formulaire impossible.', [
                'form_key' => $formKey,
                'user_id' => $user->id,
                'exception' => $e::class,
            ]);
        }
    }

    /**
     * Supprime les brouillons dont la date d'expiration est atteinte.
     */
    public function purge(): int
    {
        return FormDraft::query()
            ->where('expires_at', '<=', now())
            ->delete();
    }

    private function purgeExpiredForKey(User $user, string $formKey): void
    {
        FormDraft::query()
            ->where('user_id', $user->id)
            ->where('form_key', $formKey)
            ->where('expires_at', '<=', now())
            ->delete();
    }
}
