<?php

namespace App\Console\Commands;

use App\Models\SocialPublication;
use App\Services\Social\SocialPublisher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Fait avancer la file de publications : programme l'annonce des articles publiés depuis
 * l'activation du mode auto (y compris ceux dont la date de publication vient de passer),
 * puis envoie les posts validés arrivés à échéance. Planifiée chaque minute, sans
 * chevauchement : un post ne part qu'une fois.
 */
#[Signature('social:publish')]
#[Description('Programme les annonces des nouveaux articles et envoie les posts de la file arrivés à échéance')]
class PublishSocialPosts extends Command
{
    public function handle(SocialPublisher $publisher): int
    {
        foreach ($publisher->postsDueForAuto() as $post) {
            $publisher->queueForPost($post);
        }

        $sent = 0;

        SocialPublication::query()->due()->oldest('scheduled_at')->limit(20)->get()
            ->each(function (SocialPublication $publication) use ($publisher, &$sent): void {
                $publisher->publish($publication);
                $sent++;
            });

        $this->info("{$sent} publication(s) envoyée(s).");

        return self::SUCCESS;
    }
}
