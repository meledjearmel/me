<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SocialPublicationRequest;
use App\Http\Resources\Api\V1\SocialPublicationResource;
use App\Models\SiteSetting;
use App\Models\SocialPublication;
use App\Services\Social\LinkedInClient;
use App\Services\Social\SocialPublisher;
use App\Services\Social\SocialQueue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Les réseaux sociaux : connexion des comptes, mode auto, et la file de publications
 * (brouillons des agents à valider, posts programmés, envoyés ou ratés).
 */
class SocialPublicationController extends Controller
{
    public function index(SocialPublisher $publisher): Response
    {
        return Inertia::render('admin/social/index', [
            'networks' => $publisher->status(),
            'publications' => SocialPublicationResource::collection(
                SocialPublication::query()->with('publishable')->latest()->limit(100)->get()
            )->resolve(),
        ]);
    }

    public function store(SocialPublicationRequest $request, SocialQueue $queue): RedirectResponse
    {
        /** @var array{network: string, locale?: string|null, body: string, link?: string|null, scheduled_at?: string|null, approved?: bool|null} $data */
        $data = $request->validated();
        $queue->create($data, SocialPublication::SOURCE_MANUAL);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Publication ajoutée à la file.')]);

        return back();
    }

    public function update(SocialPublicationRequest $request, SocialPublication $socialPublication, SocialQueue $queue): RedirectResponse
    {
        /** @var array{body?: string, link?: string|null, scheduled_at?: string|null, approved?: bool|null} $data */
        $data = $request->validated();
        $queue->update($socialPublication, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Publication mise à jour.')]);

        return back();
    }

    public function destroy(SocialPublication $socialPublication, SocialQueue $queue): RedirectResponse
    {
        $queue->cancel($socialPublication);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Publication annulée.')]);

        return back();
    }

    /** Mode auto et langue des annonces. */
    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'linkedin_auto' => ['required', 'boolean'],
            'linkedin_locale' => ['required', 'in:fr,en'],
        ]);

        $settings = SiteSetting::current();
        $isTurningOn = $data['linkedin_auto'] && ! $settings->linkedin_auto;

        $settings->update([
            'linkedin_auto' => $data['linkedin_auto'],
            'linkedin_locale' => $data['linkedin_locale'],
            // Seuls les articles publiés après l'activation partent d'eux-mêmes.
            'linkedin_auto_since' => $data['linkedin_auto'] ? ($isTurningOn ? now() : $settings->linkedin_auto_since) : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Réglages enregistrés.')]);

        return back();
    }

    public function connectLinkedin(Request $request, LinkedInClient $linkedIn): SymfonyResponse
    {
        if (! $linkedIn->isConfigured()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Renseignez LINKEDIN_CLIENT_ID et LINKEDIN_CLIENT_SECRET dans la configuration du serveur.')]);

            return back();
        }

        $state = Str::random(40);
        $request->session()->put('linkedin_oauth_state', $state);

        return Inertia::location($linkedIn->authorizeUrl(route('admin.social.linkedin.callback'), $state));
    }

    public function linkedinCallback(Request $request, LinkedInClient $linkedIn): RedirectResponse
    {
        $expectedState = $request->session()->pull('linkedin_oauth_state');

        if (blank($expectedState) || ! hash_equals((string) $expectedState, (string) $request->query('state'))) {
            return $this->backToIndex('error', __('Connexion LinkedIn refusée : la demande a expiré, recommencez.'));
        }

        if (blank($request->query('code'))) {
            return $this->backToIndex('error', __('Connexion LinkedIn annulée.'));
        }

        try {
            $account = $linkedIn->connect((string) $request->query('code'), route('admin.social.linkedin.callback'));
        } catch (RuntimeException $exception) {
            return $this->backToIndex('error', $exception->getMessage());
        }

        SiteSetting::current()->update([
            'linkedin_access_token' => $account['access_token'],
            'linkedin_token_expires_at' => now()->addSeconds($account['expires_in']),
            'linkedin_author_urn' => $account['author_urn'],
            'linkedin_name' => $account['name'],
        ]);

        return $this->backToIndex('success', __('LinkedIn connecté.'));
    }

    public function disconnectLinkedin(): RedirectResponse
    {
        SiteSetting::current()->update([
            'linkedin_access_token' => null,
            'linkedin_token_expires_at' => null,
            'linkedin_author_urn' => null,
            'linkedin_name' => null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('LinkedIn déconnecté.')]);

        return back();
    }

    private function backToIndex(string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('admin.social.index');
    }
}
