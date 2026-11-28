<?php

namespace FlareIA\Sdk\Laravel\Outbox;

use FlareIA\Sdk\Laravel\Jobs\DeliverFlareiaOutbox;
use FlareIA\Sdk\Laravel\Models\FlareiaOutbox;
use FlareIA\Sdk\Laravel\Support\Configuration;
use Illuminate\Support\Facades\Log;
use Throwable;

class OutboxStore
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function storeAndQueue(string $endpoint, array $payload, ?string $connection, ?string $queue): void
    {
        try {
            $record = FlareiaOutbox::query()->create([
                'endpoint' => $endpoint,
                'payload' => $payload,
            ]);
        } catch (Throwable $exception) {
            Log::warning('FlareIA could not store the outbox payload.', [
                'exception' => $exception->getMessage(),
            ]);

            return;
        }

        $this->queue($record, $connection, $queue);
    }

    public function queue(FlareiaOutbox $record, ?string $connection, ?string $queue): void
    {
        $claimed = FlareiaOutbox::query()
            ->whereKey($record->getKey())
            ->whereNull('queued_at')
            ->update([
                'queued_at' => now(),
                'failed_at' => null,
            ]);

        if ($claimed === 0) {
            return;
        }

        try {
            $job = new DeliverFlareiaOutbox($record->fresh() ?? $record);

            if (is_string($connection) && $connection !== '') {
                $job->onConnection($connection);
            }

            $resolvedQueue = Configuration::resolveSenderQueue($queue, $connection);

            if (is_string($resolvedQueue) && $resolvedQueue !== '') {
                $job->onQueue($resolvedQueue);
            }

            dispatch($job);
        } catch (Throwable $exception) {
            FlareiaOutbox::query()->whereKey($record->getKey())->update(['queued_at' => null]);

            Log::warning('FlareIA could not queue the outbox payload.', [
                'id' => (string) $record->getKey(),
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
