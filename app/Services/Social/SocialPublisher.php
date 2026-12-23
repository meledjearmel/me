<?php

namespace App\Services\Social;

use App\Enums\ProjectStatus;
use App\Enums\SocialNetwork;
use App\Enums\SocialPublicationStatus;
use App\Jobs\SendPushNotification;
use App\Models\Post;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\SocialPublication;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * La file de publications sur les réseaux : programme l'annonce des articles et projets
 * publiés (mode auto), envoie les posts arrivés à échéance, et garde l'erreur d'un envoi
 * raté (signalée sur le téléphone) sans jamais la lever vers l'appelant.
 */
class SocialPublisher
{
    public function __construct(private readonly LinkedInClient $linkedIn) {}

    /** Le réseau est connecté (jeton présent et pas expiré). */
    public function isConnected(SocialNetwork $network): bool
    {
        $settings = SiteSetting::current();

        return match ($network) {
            SocialNetwork::Linkedin => filled($settings->linkedin_access_token)
                && filled($settings->linkedin_author_urn)
                && ($settings->linkedin_token_expires_at === null || $settings->linkedin_token_expires_at->isFuture()),
        };
    }

    /**
     * L'état de chaque réseau, sans jamais le jeton.
     *
     * @return array<string, array{configured: bool, connected: bool, name: string|null, expires_at: string|null, auto: bool, locale: string}>
     */
    public function status(): array
    {
        $settings = SiteSetting::current();

        return [
            SocialNetwork::Linkedin->value => [
                'configured' => $this->linkedIn->isConfigured(),
                'connected' => $this->isConnected(SocialNetwork::Linkedin),
                'name' => $settings->linkedin_name,
                'expires_at' => $settings->linkedin_token_expires_at?->toIso8601String(),
                'auto' => (bool) $settings->linkedin_auto,
                'locale' => $settings->linkedin_locale ?: 'fr',
            ],
        ];
    }

    /** Envoie un post validé ; le résultat (ou l'erreur) est enregistré sur la publication. */
    public function publish(SocialPublication $publication): SocialPublication
    {
        if ($publication->status !== SocialPublicationStatus::Scheduled) {
            return $publication;
        }

        try {
            if (! $this->isConnected($publication->network)) {
                throw new RuntimeException("{$publication->network->label()} n'est pas connecté (ou la connexion a expiré) : reconnectez-le depuis l'administration.");
            }

            $settings = SiteSetting::current();
            $result = match ($publication->network) {
                SocialNetwork::Linkedin => $this->linkedIn->publish(
                    (string) $settings->linkedin_access_token,
                    (string) $settings->linkedin_author_urn,
                    $publication->body,
                    $publication->link,
                    $this->linkTitle($publication),
                ),
            };

            $publication->fill([
                'status' => SocialPublicationStatus::Published,
                'published_at' => now(),
                'external_id' => $result['id'],
                'external_url' => $result['url'],
                'error' => null,
            ])->save();
        } catch (Throwable $exception) {
            $publication->fill(['status' => SocialPublicationStatus::Failed, 'error' => mb_substr($exception->getMessage(), 0, 1000)])->save();

            SendPushNotification::dispatch(
                "Publication {$publication->network->label()} échouée",
                Str::limit($exception->getMessage(), 120),
                ['type' => 'social_publication', 'id' => (string) $publication->id],
            );
        }

        return $publication;
    }

    /**
     * Programme l'annonce d'un article publié sur chaque réseau en mode auto, une seule fois.
     *
     * @return Collection<int, SocialPublication>
     */
    public function queueForPost(Post $post): Collection
    {
        if (! $post->isPublished()) {
            return collect();
        }

        return $this->queueFor($post, function (string $locale) use ($post): array {
            $title = $post->getTranslation('title', $locale);
            $text = $post->social_texts[$locale]['linkedin'] ?? null;

            return [
                'body' => filled($text) ? $text : trim($title."\n\n".$post->getTranslation('excerpt', $locale, false)),
                'link' => route('blog.show', ['locale' => $locale, 'post' => $post->slug]),
            ];
        });
    }

    /**
     * Programme l'annonce d'un projet publié sur chaque réseau en mode auto, une seule fois.
     *
     * @return Collection<int, SocialPublication>
     */
    public function queueForProject(Project $project): Collection
    {
        if ($project->status !== ProjectStatus::Published) {
            return collect();
        }

        return $this->queueFor($project, fn (string $locale): array => [
            'body' => trim(($locale === 'fr' ? 'Nouvelle étude de cas : ' : 'New case study: ').$project->getTranslation('title', $locale)."\n\n".$project->getTranslation('tagline', $locale, false)),
            'link' => route('projects.show', ['locale' => $locale, 'project' => $project->slug]),
        ]);
    }

    /**
     * Les articles publiés depuis l'activation du mode auto, pas encore annoncés.
     *
     * @return Collection<int, Post>
     */
    public function postsDueForAuto(): Collection
    {
        $settings = SiteSetting::current();

        if (! $settings->linkedin_auto || $settings->linkedin_auto_since === null) {
            return collect();
        }

        return Post::query()
            ->published()
            ->where('published_at', '>=', $settings->linkedin_auto_since)
            ->whereDoesntHave('socialPublications')
            ->get();
    }

    /** Ajoute le suivi de la source (UTM) au lien, pour voir dans les statistiques ce que rapporte chaque réseau. */
    public static function trackedLink(string $link, SocialNetwork $network): string
    {
        $separator = str_contains($link, '?') ? '&' : '?';

        return $link.$separator.http_build_query(['utm_source' => $network->value, 'utm_medium' => 'social', 'utm_campaign' => 'auto']);
    }

    /**
     * @param  callable(string): array{body: string, link: string}  $content
     * @return Collection<int, SocialPublication>
     */
    private function queueFor(Post|Project $publishable, callable $content): Collection
    {
        $settings = SiteSetting::current();
        $queued = collect();

        foreach (SocialNetwork::cases() as $network) {
            $isAuto = match ($network) {
                SocialNetwork::Linkedin => (bool) $settings->linkedin_auto,
            };

            if (! $isAuto || $publishable->socialPublications()->where('network', $network->value)->exists()) {
                continue;
            }

            $locale = $settings->linkedin_locale ?: 'fr';
            ['body' => $body, 'link' => $link] = $content($locale);

            $queued->push($publishable->socialPublications()->create([
                'network' => $network,
                'locale' => $locale,
                'body' => Str::limit($body, $network->maxLength() - 3),
                'link' => self::trackedLink($link, $network),
                'status' => SocialPublicationStatus::Scheduled,
                'source' => SocialPublication::SOURCE_AUTO,
                'scheduled_at' => now(),
            ]));
        }

        return $queued;
    }

    private function linkTitle(SocialPublication $publication): ?string
    {
        $publishable = $publication->publishable;

        return $publishable instanceof Post || $publishable instanceof Project
            ? $publishable->getTranslation('title', $publication->locale)
            : null;
    }
}
