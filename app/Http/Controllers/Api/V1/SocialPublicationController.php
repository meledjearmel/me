<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SocialPublicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SocialPublicationRequest;
use App\Http\Resources\Api\V1\SocialPublicationResource;
use App\Models\SocialPublication;
use App\Services\Social\SocialPublisher;
use App\Services\Social\SocialQueue;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * @tags Réseaux sociaux
 */
class SocialPublicationController extends Controller
{
    /**
     * File de publications
     *
     * Les 100 derniers posts, les plus récents d'abord : brouillons proposés par les agents
     * (`draft`, à valider), programmés (`scheduled`), envoyés (`published`, avec
     * `external_url`), ratés (`failed`, avec `error`) ou annulés.
     */
    #[QueryParameter('status', description: 'Filtrer par statut : draft, scheduled, published, failed, cancelled.', type: 'string')]
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(SocialPublicationStatus::class)]]);

        return SocialPublicationResource::collection(
            SocialPublication::query()
                ->with('publishable')
                ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
                ->latest()
                ->limit(100)
                ->get()
        );
    }

    /**
     * Comptes connectés
     *
     * Pour chaque réseau : identifiants d'application configurés sur le serveur, compte
     * connecté (nom, expiration de la connexion : LinkedIn la limite à 60 jours), mode auto
     * (chaque article ou projet publié est annoncé) et langue des annonces. Connecter un
     * compte se fait depuis l'administration web (OAuth).
     *
     * @response array<string, array{configured: bool, connected: bool, name: string|null, expires_at: string|null, auto: bool, locale: string}>
     */
    public function networks(SocialPublisher $publisher): JsonResponse
    {
        return response()->json($publisher->status());
    }

    /**
     * Ajouter un post
     *
     * Programmé directement (vide `scheduled_at` = au plus tôt, au passage suivant de la file,
     * chaque minute).
     */
    public function store(SocialPublicationRequest $request, SocialQueue $queue): JsonResponse
    {
        /** @var array{network: string, locale?: string|null, body: string, link?: string|null, scheduled_at?: string|null, approved?: bool|null} $data */
        $data = $request->validated();

        return (new SocialPublicationResource($queue->create($data, SocialPublication::SOURCE_MANUAL)))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Modifier ou valider un post
     *
     * Texte, lien, date ; `approved: true` valide un brouillon d'agent, ou relance un envoi
     * raté. Sans effet sur un post envoyé ou annulé (`is_editable` vaut false).
     */
    public function update(SocialPublicationRequest $request, SocialPublication $socialPublication, SocialQueue $queue): SocialPublicationResource
    {
        /** @var array{body?: string, link?: string|null, scheduled_at?: string|null, approved?: bool|null} $data */
        $data = $request->validated();

        return new SocialPublicationResource($queue->update($socialPublication, $data)->load('publishable'));
    }

    /**
     * Annuler un post
     *
     * Le post reste dans la file, au statut `cancelled`.
     */
    public function destroy(SocialPublication $socialPublication, SocialQueue $queue): SocialPublicationResource
    {
        return new SocialPublicationResource($queue->cancel($socialPublication)->load('publishable'));
    }
}
