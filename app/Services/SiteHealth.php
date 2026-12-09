<?php

namespace App\Services;

use App\Enums\SocialPublicationStatus;
use App\Models\PostSyndication;
use App\Models\SiteSetting;
use App\Models\SocialPublication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * L'état de santé du site pour les agents de surveillance : tâches en échec, file d'attente
 * qui n'avance plus, republications ratées et dernières erreurs du journal. Le statut global
 * (ok, warning, critical) dit s'il faut prévenir le développeur.
 */
class SiteHealth
{
    /** Au-delà, des tâches en attente depuis si longtemps signalent un worker arrêté. */
    public const STALLED_QUEUE_MINUTES = 15;

    /** Quantité lue à la fin du journal : assez pour les dernières erreurs, sans charger tout le fichier. */
    private const LOG_TAIL_BYTES = 262144;

    /**
     * @param  string|null  $logDirectory  Dossier des journaux (storage/logs par défaut).
     */
    public function __construct(private ?string $logDirectory = null) {}

    /**
     * @return array{
     *     status: 'ok'|'warning'|'critical',
     *     checked_at: string,
     *     problems: list<string>,
     *     failed_jobs: array{last_24h: int, recent: list<array{id: int, job: string, queue: string, error: string, failed_at: string}>},
     *     queue: array{pending: int, oldest_minutes: int|null, stalled: bool},
     *     syndications: array{failed: int, recent: list<array{post_id: int, platform: string, error: string|null, updated_at: string|null}>},
     *     social: array{failed: int, drafts_to_review: int, linkedin_expires_in_days: int|null},
     *     log_errors: list<array{at: string, message: string}>
     * }
     */
    public function check(): array
    {
        $failedJobs = $this->failedJobs();
        $queue = $this->queue();
        $syndications = $this->syndications();
        $logErrors = $this->logErrors();

        $problems = [];

        if ($queue['stalled']) {
            $problems[] = "File d'attente bloquée : {$queue['pending']} tâche(s), la plus ancienne attend depuis {$queue['oldest_minutes']} min (worker arrêté ?).";
        }

        if ($failedJobs['last_24h'] > 0) {
            $problems[] = "{$failedJobs['last_24h']} tâche(s) en échec ces dernières 24 h.";
        }

        if ($syndications['failed'] > 0) {
            $problems[] = "{$syndications['failed']} republication(s) d'article en échec.";
        }

        $social = $this->social();

        if ($social['failed'] > 0) {
            $problems[] = "{$social['failed']} publication(s) sur les réseaux en échec.";
        }

        if ($social['linkedin_expires_in_days'] !== null && $social['linkedin_expires_in_days'] <= 7) {
            $problems[] = $social['linkedin_expires_in_days'] <= 0
                ? 'La connexion LinkedIn a expiré : reconnectez-la dans Réseaux sociaux.'
                : "La connexion LinkedIn expire dans {$social['linkedin_expires_in_days']} jour(s) : reconnectez-la dans Réseaux sociaux.";
        }

        if ($logErrors !== []) {
            $problems[] = count($logErrors).' erreur(s) récente(s) dans le journal.';
        }

        $status = match (true) {
            $queue['stalled'] || $failedJobs['last_24h'] >= 5 => 'critical',
            $problems !== [] => 'warning',
            default => 'ok',
        };

        return [
            'status' => $status,
            'checked_at' => now()->toIso8601String(),
            'problems' => $problems,
            'failed_jobs' => $failedJobs,
            'queue' => $queue,
            'syndications' => $syndications,
            'social' => $social,
            'log_errors' => $logErrors,
        ];
    }

    /**
     * @return array{failed: int, drafts_to_review: int, linkedin_expires_in_days: int|null}
     */
    private function social(): array
    {
        $expiresAt = SiteSetting::current()->linkedin_token_expires_at;

        return [
            'failed' => SocialPublication::query()->where('status', SocialPublicationStatus::Failed)->count(),
            'drafts_to_review' => SocialPublication::query()->where('status', SocialPublicationStatus::Draft)->count(),
            'linkedin_expires_in_days' => $expiresAt === null ? null : (int) floor(now()->diffInDays($expiresAt, false)),
        ];
    }

    /**
     * @return array{last_24h: int, recent: list<array{id: int, job: string, queue: string, error: string, failed_at: string}>}
     */
    private function failedJobs(): array
    {
        $recent = array_values(DB::table('failed_jobs')->latest('failed_at')->limit(5)->get()
            ->map(fn (object $job): array => [
                'id' => (int) $job->id,
                'job' => (string) (json_decode($job->payload, true)['displayName'] ?? 'inconnue'),
                'queue' => (string) $job->queue,
                'error' => Str::limit(Str::before((string) $job->exception, "\n"), 300),
                'failed_at' => (string) $job->failed_at,
            ])->all());

        return [
            'last_24h' => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count(),
            'recent' => $recent,
        ];
    }

    /**
     * @return array{pending: int, oldest_minutes: int|null, stalled: bool}
     */
    private function queue(): array
    {
        if (config('queue.default') !== 'database') {
            return ['pending' => 0, 'oldest_minutes' => null, 'stalled' => false];
        }

        $pending = DB::table('jobs')->whereNull('reserved_at')->count();
        $oldest = DB::table('jobs')->whereNull('reserved_at')->min('available_at');
        $oldestMinutes = $oldest === null ? null : max(0, (int) floor((now()->getTimestamp() - (int) $oldest) / 60));

        return [
            'pending' => $pending,
            'oldest_minutes' => $oldestMinutes,
            'stalled' => $oldestMinutes !== null && $oldestMinutes >= self::STALLED_QUEUE_MINUTES,
        ];
    }

    /**
     * @return array{failed: int, recent: list<array{post_id: int, platform: string, error: string|null, updated_at: string|null}>}
     */
    private function syndications(): array
    {
        $failed = PostSyndication::query()->where('status', PostSyndication::FAILED);

        return [
            'failed' => (clone $failed)->count(),
            'recent' => array_values($failed->latest('updated_at')->limit(5)->get()
                ->map(fn (PostSyndication $syndication): array => [
                    'post_id' => (int) $syndication->post_id,
                    'platform' => $syndication->platform->value,
                    'error' => $syndication->error === null ? null : Str::limit($syndication->error, 300),
                    'updated_at' => $syndication->updated_at?->toIso8601String(),
                ])->all()),
        ];
    }

    /**
     * Les erreurs des 24 dernières heures à la fin du journal le plus récent, les plus récentes d'abord.
     *
     * @return list<array{at: string, message: string}>
     */
    private function logErrors(): array
    {
        $files = File::glob(($this->logDirectory ?? storage_path('logs')).'/*.log') ?: [];

        if ($files === []) {
            return [];
        }

        usort($files, fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        $handle = fopen($files[0], 'r');

        if ($handle === false) {
            return [];
        }

        $size = filesize($files[0]) ?: 0;
        fseek($handle, max(0, $size - self::LOG_TAIL_BYTES));
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\] \w+\.(?:ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $tail, $matches, PREG_SET_ORDER);

        $since = now()->subDay();

        return array_values(collect($matches)
            ->filter(fn (array $match): bool => now()->parse($match[1])->greaterThanOrEqualTo($since))
            ->reverse()
            ->take(10)
            ->map(fn (array $match): array => ['at' => $match[1], 'message' => Str::limit(trim($match[2]), 300)])
            ->all());
    }
}
