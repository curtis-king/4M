<?php

namespace App\Http\Controllers;

use App\Services\FormDraftException;
use App\Services\FormDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FormDraftController extends Controller
{
    public function __construct(private readonly FormDraftService $drafts) {}

    public function show(Request $request, string $formKey): JsonResponse
    {
        try {
            $draft = $this->drafts->get($request->user(), $formKey);
        } catch (FormDraftException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->json([
            'form_key' => $draft['form_key'],
            'payload' => $draft['payload'],
            'saved_at' => $draft['saved_at'],
            'expires_at' => $draft['expires_at'],
            'is_expired' => false,
        ]);
    }

    public function update(Request $request, string $formKey): JsonResponse
    {
        $requested = $request->json('payload', $request->input('payload'));
        if (! is_array($requested)) {
            return response()->json([
                'message' => 'Le brouillon est invalide.',
                'errors' => ['payload' => ['Le brouillon doit être un objet JSON.']],
            ], 422);
        }

        try {
            $draft = $this->drafts->save($request->user(), $formKey, $requested);
        } catch (FormDraftException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->json([
            'form_key' => $draft['form_key'],
            'saved_at' => $draft['saved_at'],
            'expires_at' => $draft['expires_at'],
        ]);
    }

    public function destroy(Request $request, string $formKey): Response|JsonResponse
    {
        try {
            $this->drafts->delete($request->user(), $formKey);
        } catch (FormDraftException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->noContent();
    }
}
