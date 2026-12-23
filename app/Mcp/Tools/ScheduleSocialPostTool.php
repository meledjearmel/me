<?php

namespace App\Mcp\Tools;

use App\Enums\SocialNetwork;
use App\Http\Resources\Api\V1\SocialPublicationResource;
use App\Models\Post;
use App\Models\Project;
use App\Models\SocialPublication;
use App\Services\Social\SocialPublisher;
use App\Services\Social\SocialQueue;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('schedule-social-post')]
#[Description('Propose un post pour un réseau social (LinkedIn pour l\'instant) dans la file de publications : il reste en brouillon tant que le développeur ne l\'a pas validé depuis l\'administration, puis part à scheduled_at. Pour annoncer un article ou un projet publié, donne post_id ou project_id : le lien (avec suivi de la source) est ajouté, ne l\'écris pas dans le texte. Préviens ensuite le développeur avec notify-owner.')]
class ScheduleSocialPostTool extends Tool
{
    public function handle(Request $request, SocialQueue $queue): Response
    {
        $data = $request->validate([
            'network' => ['required', Rule::enum(SocialNetwork::class)],
            'body' => ['required', 'string', 'max:3000'],
            'locale' => ['nullable', Rule::in(['fr', 'en'])],
            'post_id' => ['nullable', 'integer', 'prohibits:project_id'],
            'project_id' => ['nullable', 'integer'],
            'link' => ['nullable', 'url', 'max:500'],
            'scheduled_at' => ['nullable', 'date', 'after:now'],
        ]);

        $network = SocialNetwork::from($data['network']);
        $locale = $data['locale'] ?? 'fr';
        $subject = null;
        $link = $data['link'] ?? null;

        if (isset($data['post_id'])) {
            $subject = Post::query()->whereKey((int) $data['post_id'])->first();

            if (! $subject?->isPublished()) {
                return Response::error('Article introuvable ou pas encore publié.');
            }

            $link = route('blog.show', ['locale' => $locale, 'post' => $subject->slug]);
        } elseif (isset($data['project_id'])) {
            $subject = Project::query()->whereKey((int) $data['project_id'])->first();
            $link = $subject?->publicUrls()[$locale] ?? null;

            if ($link === null) {
                return Response::error('Projet introuvable ou pas encore publié.');
            }
        }

        $publication = $queue->create([
            'network' => $network->value,
            'locale' => $locale,
            'body' => $data['body'],
            'link' => $link === null ? null : SocialPublisher::trackedLink($link, $network),
            'scheduled_at' => $data['scheduled_at'] ?? null,
        ], SocialPublication::SOURCE_AGENT);

        $subject?->socialPublications()->save($publication);

        return Response::json([
            'publication' => (new SocialPublicationResource($publication->refresh()->load('publishable')))->resolve(),
            'admin_url' => route('admin.social.index'),
            'next_step' => 'Brouillon : le développeur doit le valider dans l\'administration (Réseaux sociaux) pour qu\'il parte.',
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'network' => $schema->string()->enum(['linkedin'])->required(),
            'body' => $schema->string()->description('Le texte du post, sans le lien. LinkedIn : une accroche en première ligne, 3 à 6 phrases courtes, 3 à 5 hashtags en fin.')->required(),
            'locale' => $schema->string()->enum(['fr', 'en'])->description('Langue du post et du lien (fr par défaut).'),
            'post_id' => $schema->integer()->description('Article publié à annoncer (voir get-catalog).'),
            'project_id' => $schema->integer()->description('Projet publié à annoncer (voir get-catalog).'),
            'link' => $schema->string()->description('Autre lien à joindre, sans article ni projet.'),
            'scheduled_at' => $schema->string()->description('Date et heure d\'envoi (ISO 8601) ; vide = dès la validation. Les meilleurs créneaux LinkedIn : mardi à jeudi, 8 h à 10 h.'),
        ];
    }
}
