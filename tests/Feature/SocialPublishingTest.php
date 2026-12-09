<?php

use App\Enums\ProjectStatus;
use App\Enums\SocialPublicationStatus;
use App\Jobs\SendPushNotification;
use App\Mcp\Servers\PortfolioServer;
use App\Mcp\Tools\ListSocialPostsTool;
use App\Mcp\Tools\ScheduleSocialPostTool;
use App\Models\Post;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\SocialPublication;
use App\Models\User;
use App\Services\Social\LinkedInClient;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    // Jamais de vraie publication depuis les tests.
    Http::preventStrayRequests();
    Http::allowStrayRequests(['*__inertia_ssr*', '*/render']);
    Queue::fake([SendPushNotification::class]);
    config(['services.linkedin.client_id' => 'client-id', 'services.linkedin.client_secret' => 'client-secret']);
    $this->settings = SiteSetting::factory()->create([
        'linkedin_access_token' => 'linkedin-secret',
        'linkedin_token_expires_at' => now()->addDays(30),
        'linkedin_author_urn' => 'urn:li:person:abc',
        'linkedin_name' => 'Armel',
    ]);
    $this->user = User::factory()->create();
});

function fakeLinkedInPosts(): void
{
    Http::fake(['api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:42'])]);
}

test('a due post is sent to LinkedIn with its link and the reserved characters escaped', function () {
    fakeLinkedInPosts();
    $publication = SocialPublication::factory()->create(['body' => 'Nouveau (test) #Laravel', 'link' => 'https://example.test/blog']);

    $this->artisan('social:publish')->assertSuccessful();

    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.linkedin.com/rest/posts'
        && $request->hasHeader('Authorization', 'Bearer linkedin-secret')
        && $request['author'] === 'urn:li:person:abc'
        && $request['commentary'] === 'Nouveau \(test\) {hashtag|\#|Laravel}'
        && $request['content']['article']['source'] === 'https://example.test/blog');

    expect($publication->refresh())
        ->status->toBe(SocialPublicationStatus::Published)
        ->external_url->toBe('https://www.linkedin.com/feed/update/urn:li:share:42/');
});

test('a post scheduled later, or an agent draft, does not leave', function () {
    fakeLinkedInPosts();
    SocialPublication::factory()->create(['scheduled_at' => now()->addHour()]);
    SocialPublication::factory()->draft()->create();

    $this->artisan('social:publish')->assertSuccessful();

    Http::assertNothingSent();
});

test('a refused post keeps the error and warns the owner', function () {
    Http::fake(['api.linkedin.com/*' => Http::response(['message' => 'Duplicate post'], 422)]);
    $publication = SocialPublication::factory()->create();

    $this->artisan('social:publish')->assertSuccessful();

    expect($publication->refresh())
        ->status->toBe(SocialPublicationStatus::Failed)
        ->error->toContain('Duplicate post');
    Queue::assertPushed(SendPushNotification::class);
});

test('an expired connection fails the post without calling LinkedIn', function () {
    $this->settings->update(['linkedin_token_expires_at' => now()->subDay()]);
    $publication = SocialPublication::factory()->create();

    $this->artisan('social:publish')->assertSuccessful();

    Http::assertNothingSent();
    expect($publication->refresh()->status)->toBe(SocialPublicationStatus::Failed);
});

test('in auto mode, a post published after activation is announced once, with a tracked link', function () {
    fakeLinkedInPosts();
    $this->settings->update(['linkedin_auto' => true, 'linkedin_auto_since' => now()->subDay()]);
    Post::factory()->create(['published_at' => now()->subDays(3)]);
    $post = Post::factory()->create(['published_at' => now()->subHour(), 'social_texts' => ['fr' => ['linkedin' => 'Mon accroche']]]);

    $this->artisan('social:publish')->assertSuccessful();
    $this->artisan('social:publish')->assertSuccessful();

    $publication = SocialPublication::query()->sole();
    expect($publication->publishable->is($post))->toBeTrue()
        ->and($publication->body)->toBe('Mon accroche')
        ->and($publication->link)->toContain('utm_source=linkedin')
        ->and($publication->status)->toBe(SocialPublicationStatus::Published);
    Http::assertSentCount(1);
});

test('without auto mode, nothing is announced', function () {
    Post::factory()->create(['published_at' => now()->subHour()]);

    $this->artisan('social:publish')->assertSuccessful();

    expect(SocialPublication::query()->count())->toBe(0);
});

test('a project that becomes published is queued in auto mode', function () {
    $this->settings->update(['linkedin_auto' => true, 'linkedin_auto_since' => now()]);
    $project = Project::factory()->create(['status' => ProjectStatus::Draft]);

    expect(SocialPublication::query()->count())->toBe(0);

    $project->update(['status' => ProjectStatus::Published]);
    $project->update(['sort_order' => 5]);

    expect($project->socialPublications()->sole())
        ->status->toBe(SocialPublicationStatus::Scheduled)
        ->body->toContain('Nouvelle étude de cas');
});

test('the admin validates an agent draft, then it can no longer be cancelled once sent', function () {
    $draft = SocialPublication::factory()->draft()->create();

    $this->actingAs($this->user)->put(route('admin.social.publications.update', $draft), ['body' => 'Texte relu', 'approved' => true])->assertRedirect();

    expect($draft->refresh())->status->toBe(SocialPublicationStatus::Scheduled)->body->toBe('Texte relu');

    $draft->update(['status' => SocialPublicationStatus::Published]);
    $this->actingAs($this->user)->delete(route('admin.social.publications.destroy', $draft))->assertRedirect();

    expect($draft->refresh()->status)->toBe(SocialPublicationStatus::Published);
});

test('the social page shows the queue without the token', function () {
    SocialPublication::factory()->draft()->create(['body' => 'Proposé par un agent']);

    $this->actingAs($this->user)->get(route('admin.social.index'))
        ->assertInertia(fn ($page) => $page->component('admin/social/index')
            ->where('networks.linkedin.connected', true)
            ->where('publications.0.body', 'Proposé par un agent'))
        ->assertDontSee('linkedin-secret');
});

test('connecting LinkedIn checks the state, then stores the account', function () {
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'new-token', 'expires_in' => 5184000]),
        'api.linkedin.com/v2/userinfo' => Http::response(['sub' => 'xyz', 'name' => 'Armel M.']),
    ]);

    $this->actingAs($this->user)->get(route('admin.social.linkedin.callback', ['code' => 'abc', 'state' => 'forged']))
        ->assertRedirect(route('admin.social.index'));
    Http::assertNothingSent();

    $this->actingAs($this->user)
        ->withSession(['linkedin_oauth_state' => 'good-state'])
        ->get(route('admin.social.linkedin.callback', ['code' => 'abc', 'state' => 'good-state']))
        ->assertRedirect(route('admin.social.index'));

    expect($this->settings->refresh())
        ->linkedin_access_token->toBe('new-token')
        ->linkedin_author_urn->toBe('urn:li:person:xyz')
        ->linkedin_name->toBe('Armel M.');
});

test('the connect button sends to LinkedIn with the posting scope', function () {
    $this->actingAs($this->user)->get(route('admin.social.linkedin.connect'))
        ->assertRedirectContains('linkedin.com/oauth/v2/authorization')
        ->assertRedirectContains(urlencode(LinkedInClient::SCOPES));
});

test('schedule-social-post saves an agent draft linked to the post, never sent before validation', function () {
    $post = Post::factory()->create(['published_at' => now()->subDay()]);
    $server = PortfolioServer::actingAs($this->user);

    $server->tool(ScheduleSocialPostTool::class, ['network' => 'linkedin', 'body' => 'Une accroche', 'post_id' => $post->id])
        ->assertOk()
        ->assertSee('Brouillon');

    $publication = $post->socialPublications()->sole();
    expect($publication)
        ->status->toBe(SocialPublicationStatus::Draft)
        ->source->toBe(SocialPublication::SOURCE_AGENT)
        ->link->toContain('utm_medium=social');

    $server->tool(ScheduleSocialPostTool::class, ['network' => 'linkedin', 'body' => 'Brouillon', 'post_id' => Post::factory()->draft()->create()->id])
        ->assertHasErrors();

    $server->tool(ListSocialPostsTool::class, ['status' => 'draft'])->assertOk()->assertSee('Une accroche');
});

test('the API lists, creates, validates and cancels posts', function () {
    Sanctum::actingAs($this->user);
    $draft = SocialPublication::factory()->draft()->create();

    $this->getJson(route('api.v1.social-publications.index', ['status' => 'draft']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.status', 'draft');

    $this->getJson(route('api.v1.social-publications.networks'))
        ->assertOk()
        ->assertJsonPath('linkedin.connected', true)
        ->assertJsonMissingPath('linkedin.access_token');

    $this->postJson(route('api.v1.social-publications.store'), ['network' => 'linkedin', 'body' => 'Depuis le mobile'])
        ->assertCreated()
        ->assertJsonPath('status', 'scheduled');

    $this->putJson(route('api.v1.social-publications.update', $draft), ['approved' => true])
        ->assertOk()
        ->assertJsonPath('status', 'scheduled');

    $this->deleteJson(route('api.v1.social-publications.destroy', $draft))
        ->assertOk()
        ->assertJsonPath('status', 'cancelled');
});
