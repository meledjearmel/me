<?php

namespace App\Services\Social;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Connexion OAuth au compte LinkedIn du développeur et publication sur son profil (API
 * Posts, droit w_member_social). Le jeton dure 60 jours : il faut ensuite reconnecter.
 */
class LinkedInClient
{
    private const string AUTHORIZE_URL = 'https://www.linkedin.com/oauth/v2/authorization';

    private const string TOKEN_URL = 'https://www.linkedin.com/oauth/v2/accessToken';

    private const string USERINFO_URL = 'https://api.linkedin.com/v2/userinfo';

    private const string POSTS_URL = 'https://api.linkedin.com/rest/posts';

    public const string SCOPES = 'openid profile w_member_social';

    public function isConfigured(): bool
    {
        return filled(config('services.linkedin.client_id')) && filled(config('services.linkedin.client_secret'));
    }

    public function authorizeUrl(string $redirectUri, string $state): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.linkedin.client_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'scope' => self::SCOPES,
        ]);
    }

    /**
     * Échange le code d'autorisation contre un jeton, puis lit le profil.
     *
     * @return array{access_token: string, expires_in: int, author_urn: string, name: string}
     *
     * @throws RuntimeException LinkedIn a refusé l'échange ou la lecture du profil.
     */
    public function connect(string $code, string $redirectUri): array
    {
        $token = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => config('services.linkedin.client_id'),
            'client_secret' => config('services.linkedin.client_secret'),
        ]);

        if ($token->failed() || blank($token->json('access_token'))) {
            throw new RuntimeException('LinkedIn : '.($token->json('error_description') ?? "connexion refusée (erreur {$token->status()})"));
        }

        $accessToken = (string) $token->json('access_token');
        $profile = Http::withToken($accessToken)->timeout(20)->get(self::USERINFO_URL);

        if ($profile->failed() || blank($profile->json('sub'))) {
            throw new RuntimeException("LinkedIn : profil illisible (erreur {$profile->status()}).");
        }

        return [
            'access_token' => $accessToken,
            'expires_in' => (int) ($token->json('expires_in') ?? 5184000),
            'author_urn' => 'urn:li:person:'.$profile->json('sub'),
            'name' => (string) ($profile->json('name') ?? ''),
        ];
    }

    /**
     * Publie un post sur le profil, avec un lien en aperçu s'il y en a un.
     *
     * @return array{id: string, url: string}
     *
     * @throws RuntimeException LinkedIn a refusé le post (message de LinkedIn).
     */
    public function publish(string $accessToken, string $authorUrn, string $text, ?string $link = null, ?string $linkTitle = null): array
    {
        $payload = [
            'author' => $authorUrn,
            'commentary' => self::littleText($text),
            'visibility' => 'PUBLIC',
            'distribution' => [
                'feedDistribution' => 'MAIN_FEED',
                'targetEntities' => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];

        if ($link !== null) {
            $payload['content'] = ['article' => array_filter(['source' => $link, 'title' => $linkTitle])];
        }

        $response = Http::withToken($accessToken)
            ->withHeaders([
                'LinkedIn-Version' => (string) config('services.linkedin.api_version'),
                'X-Restli-Protocol-Version' => '2.0.0',
            ])
            ->timeout(20)
            ->post(self::POSTS_URL, $payload);

        if ($response->failed()) {
            throw new RuntimeException('LinkedIn : '.($response->json('message') ?? "erreur {$response->status()}"));
        }

        $id = (string) ($response->header('x-restli-id') ?: $response->json('id'));

        return ['id' => $id, 'url' => "https://www.linkedin.com/feed/update/{$id}/"];
    }

    /**
     * Le texte au format « little text » de LinkedIn : les caractères réservés sont échappés,
     * sauf dans les hashtags, convertis pour rester cliquables.
     */
    public static function littleText(string $text): string
    {
        $escaped = (string) preg_replace('/([\\\\|{}@\[\]()<>#*_~])/', '\\\\$1', $text);

        return (string) preg_replace('/\\\\#([\p{L}\p{N}_]+)/u', '{hashtag|\\\\#|$1}', $escaped);
    }
}
