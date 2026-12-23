<?php

namespace App\Mcp\Tools;

use App\Enums\SocialPublicationStatus;
use App\Http\Resources\Api\V1\SocialPublicationResource;
use App\Models\SocialPublication;
use App\Services\Social\SocialPublisher;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-social-posts')]
#[Description('La file de publications sur les réseaux : brouillons à valider, posts programmés, envoyés (avec leur lien) ou ratés (avec l\'erreur), et l\'état des comptes connectés (LinkedIn : connecté, date d\'expiration de la connexion, mode auto). À lire avant schedule-social-post pour ne pas annoncer deux fois la même chose.')]
#[IsReadOnly]
class ListSocialPostsTool extends Tool
{
    public function handle(Request $request, SocialPublisher $publisher): Response
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(SocialPublicationStatus::class)],
        ]);

        $publications = SocialPublication::query()
            ->with('publishable')
            ->when(isset($data['status']), fn ($query) => $query->where('status', $data['status']))
            ->latest()
            ->limit(50)
            ->get();

        return Response::json([
            'networks' => $publisher->status(),
            'publications' => SocialPublicationResource::collection($publications)->resolve(),
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['draft', 'scheduled', 'published', 'failed', 'cancelled'])->description('Filtrer par statut.'),
        ];
    }
}
