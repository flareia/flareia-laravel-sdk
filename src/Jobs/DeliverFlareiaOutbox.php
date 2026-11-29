<?php

namespace FlareIA\Sdk\Laravel\Jobs;

use FlareIA\Sdk\Laravel\Models\FlareiaOutbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads one stored payload and posts it to FlareIA.
 *
 * The queue message carries the model identifier only. SerializesModels
 * reloads the row, so the JSON body never enters SQS.
 */
class DeliverFlareiaOutbox implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public FlareiaOutbox $outbox,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 180];
    }

    /**
     * One delivery at a time. Parallel workers each posting a large trace
     * exhaust the ingest database and CloudFront answers 503 for the site too.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('flareia-outbox'))
                ->releaseAfter(15)
                ->expireAfter(180),
        ];
    }

    public function handle(): void
    {
        $outbox = $this->outbox->fresh();

        if ($outbox === null) {
            return;
        }

        $timeout = max(10, (int) config('flareia.timeout', 2));

        $response = Http::withHeader('x-api-token', (string) config('flareia.api_key'))
            ->timeout($timeout)
            ->post($outbox->endpoint, $outbox->payload);

        if ($response->failed()) {
            throw new RuntimeException('FlareIA ingest failed with HTTP '.$response->status().'.');
        }

        $outbox->delete();
    }

    public function failed(?\Throwable $exception): void
    {
        $outbox = $this->outbox->fresh();

        if ($outbox === null) {
            return;
        }

        $outbox->forceFill([
            'queued_at' => null,
            'failed_at' => now(),
        ])->save();
    }
}
