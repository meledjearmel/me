<?php

use App\Enums\SyndicationPlatform;
use App\Jobs\SendPushNotification;
use App\Mail\OwnerAlertMail;
use App\Mcp\Servers\PortfolioServer;
use App\Mcp\Tools\GetHealthTool;
use App\Mcp\Tools\NotifyOwnerTool;
use App\Models\Post;
use App\Models\PostSyndication;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Mail::fake();
    Queue::fake();
    RateLimiter::clear('mcp:notify-owner');
    config(['queue.default' => 'database']);
    $this->server = PortfolioServer::actingAs(User::factory()->create());
});

test('get-health reports ok when nothing is wrong', function () {
    $this->server->tool(GetHealthTool::class)
        ->assertOk()
        ->assertSee('ok')
        ->assertDontSee('critical');
});

test('get-health flags failed jobs, a stalled queue and failed syndications', function () {
    DB::table('failed_jobs')->insert([
        'uuid' => (string) str()->uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'App\\Jobs\\SyndicatePost']),
        'exception' => "RuntimeException: dev.to a refusé l'article\n#0 trace",
        'failed_at' => now()->subHour(),
    ]);
    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => 0,
        'available_at' => now()->subMinutes(30)->timestamp,
        'created_at' => now()->subMinutes(30)->timestamp,
    ]);
    Post::factory()->create()->syndications()->create([
        'platform' => SyndicationPlatform::DevTo,
        'status' => PostSyndication::FAILED,
        'error' => 'Clé API invalide',
    ]);

    $this->server->tool(GetHealthTool::class)
        ->assertOk()
        ->assertSee('critical')
        ->assertSee('App\\\\Jobs\\\\SyndicatePost')
        ->assertSee('Clé API invalide')
        ->assertSee('File d\'attente bloquée');
});

test('notify-owner pushes to the phone, and emails only urgent alerts', function () {
    Profile::factory()->create(['email' => 'owner@example.test']);

    $this->server->tool(NotifyOwnerTool::class, ['title' => 'Brouillon prêt', 'body' => 'Un article attend ta relecture.'])
        ->assertOk()
        ->assertSee('téléphone');

    Queue::assertPushed(SendPushNotification::class, fn (SendPushNotification $job): bool => $job->title === 'Brouillon prêt' && $job->data['type'] === 'agent_alert');
    Mail::assertNothingQueued();

    $this->server->tool(NotifyOwnerTool::class, ['title' => 'Site en panne', 'body' => 'La file est bloquée.', 'level' => 'urgent'])
        ->assertOk()
        ->assertSee('email');

    Mail::assertQueued(OwnerAlertMail::class, fn (OwnerAlertMail $mail): bool => $mail->hasTo('owner@example.test') && $mail->level === 'urgent');
});

test('notify-owner refuses to flood the owner', function () {
    foreach (range(1, NotifyOwnerTool::MAX_PER_HOUR) as $attempt) {
        $this->server->tool(NotifyOwnerTool::class, ['title' => "Alerte {$attempt}", 'body' => 'Test.'])->assertOk();
    }

    $this->server->tool(NotifyOwnerTool::class, ['title' => 'Une de trop', 'body' => 'Test.'])->assertHasErrors();

    Queue::assertPushed(SendPushNotification::class, NotifyOwnerTool::MAX_PER_HOUR);
});

test('the API exposes the same health report to the admin', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.health'))
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonStructure(['problems', 'failed_jobs', 'queue', 'syndications', 'log_errors']);
});

test('the health API requires authentication', function () {
    $this->app['auth']->forgetGuards();

    $this->getJson(route('api.v1.health'))->assertUnauthorized();
});
