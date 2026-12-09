<?php

namespace App\Mcp\Tools;

use App\Jobs\SendPushNotification;
use App\Mail\OwnerAlertMail;
use App\Models\Profile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('notify-owner')]
#[Description('Prévient le développeur sur son téléphone (notification de l\'app d\'administration) ; par email aussi si le niveau est urgent ou si email vaut true. Réservé à ce qui demande son attention : une panne, une demande importante, un brouillon prêt à valider. Un message court, en français, qui dit quoi faire. Limité à 20 alertes par heure.')]
class NotifyOwnerTool extends Tool
{
    public const MAX_PER_HOUR = 20;

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:500'],
            'level' => ['nullable', 'in:info,warning,urgent'],
            'email' => ['nullable', 'boolean'],
            'url' => ['nullable', 'url', 'max:500'],
        ]);

        if (RateLimiter::tooManyAttempts('mcp:notify-owner', self::MAX_PER_HOUR)) {
            return Response::error('Trop d\'alertes envoyées cette heure-ci : regroupe-les en une seule, ou attends.');
        }

        RateLimiter::hit('mcp:notify-owner', 3600);

        $level = $data['level'] ?? 'info';
        $prefix = match ($level) {
            'urgent' => '🚨 ',
            'warning' => '⚠️ ',
            default => '',
        };

        SendPushNotification::dispatch($prefix.$data['title'], $data['body'], array_filter([
            'type' => 'agent_alert',
            'level' => $level,
            'url' => $data['url'] ?? null,
        ]));

        $sentByEmail = false;

        if ($level === 'urgent' || ($data['email'] ?? false)) {
            $ownerEmail = Profile::query()->value('email');

            if ($ownerEmail) {
                Mail::to($ownerEmail)->queue(new OwnerAlertMail($data['title'], $data['body'], $level, $data['url'] ?? null));
                $sentByEmail = true;
            }
        }

        return Response::text($sentByEmail ? 'Alerte envoyée sur le téléphone et par email.' : 'Alerte envoyée sur le téléphone.');
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Titre court (80 caractères au plus).')->required(),
            'body' => $schema->string()->description('Ce qui se passe et ce qu\'il faut faire (500 caractères au plus).')->required(),
            'level' => $schema->string()->enum(['info', 'warning', 'urgent'])->description('info par défaut ; urgent envoie aussi un email.'),
            'email' => $schema->boolean()->description('true pour envoyer aussi un email, quel que soit le niveau.'),
            'url' => $schema->string()->description('Lien utile (page d\'administration, élément à valider).'),
        ];
    }
}
