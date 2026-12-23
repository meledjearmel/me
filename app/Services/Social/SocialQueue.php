<?php

namespace App\Services\Social;

use App\Enums\SocialPublicationStatus;
use App\Models\SocialPublication;
use Illuminate\Support\Facades\Date;

/**
 * Ajouter, modifier, valider ou annuler un post de la file, de la même façon depuis
 * l'administration, l'API et le serveur MCP. Un post envoyé ou annulé ne change plus.
 */
class SocialQueue
{
    /**
     * @param  array{network: string, locale?: string|null, body: string, link?: string|null, scheduled_at?: string|null, approved?: bool|null}  $data
     */
    public function create(array $data, string $source): SocialPublication
    {
        $isApproved = $source !== SocialPublication::SOURCE_AGENT || ($data['approved'] ?? false);

        return SocialPublication::query()->create([
            'network' => $data['network'],
            'locale' => $data['locale'] ?? 'fr',
            'body' => $data['body'],
            'link' => $data['link'] ?? null,
            'status' => $isApproved ? SocialPublicationStatus::Scheduled : SocialPublicationStatus::Draft,
            'source' => $source,
            'scheduled_at' => isset($data['scheduled_at']) ? Date::parse($data['scheduled_at']) : now(),
        ]);
    }

    /**
     * Modifie un post encore modifiable ; approved valide un brouillon, ou relance un envoi raté.
     *
     * @param  array{body?: string, link?: string|null, scheduled_at?: string|null, approved?: bool|null}  $data
     */
    public function update(SocialPublication $publication, array $data): SocialPublication
    {
        if (! $publication->isEditable()) {
            return $publication;
        }

        $publication->fill(array_intersect_key($data, array_flip(['body', 'link'])));

        if (array_key_exists('scheduled_at', $data)) {
            $publication->scheduled_at = $data['scheduled_at'] === null ? now() : Date::parse($data['scheduled_at']);
        }

        if ($data['approved'] ?? false) {
            $publication->status = SocialPublicationStatus::Scheduled;
            $publication->error = null;
        }

        $publication->save();

        return $publication;
    }

    public function cancel(SocialPublication $publication): SocialPublication
    {
        if ($publication->isEditable()) {
            $publication->update(['status' => SocialPublicationStatus::Cancelled]);
        }

        return $publication;
    }
}
