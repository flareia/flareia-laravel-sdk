<?php

namespace FlareIA\Sdk\Laravel\Console;

use FlareIA\Sdk\Laravel\Models\FlareiaOutbox;
use FlareIA\Sdk\Laravel\Outbox\OutboxStore;
use FlareIA\Sdk\Laravel\Support\OutboxConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DispatchFlareiaOutboxCommand extends Command
{
    protected $signature = 'flareia:dispatch-outbox';

    protected $description = 'Queue FlareIA outbox rows whose id was not published';

    public function handle(OutboxStore $store): int
    {
        $connection = OutboxConnection::name();

        try {
            if (! Schema::connection($connection)->hasTable('flareia_outbox')) {
                return self::SUCCESS;
            }
        } catch (Throwable) {
            return self::SUCCESS;
        }

        /** @var array<string, mixed> $senderConfig */
        $senderConfig = config('flareia.sender.config', []);
        $queueConnection = isset($senderConfig['connection']) ? (string) $senderConfig['connection'] : null;
        $queue = isset($senderConfig['queue']) ? (string) $senderConfig['queue'] : null;

        FlareiaOutbox::outboxQuery()
            ->select('id')
            ->whereNull('queued_at')
            ->where('created_at', '<=', now()->subSeconds(30))
            ->where(function ($query): void {
                $query->whereNull('failed_at')
                    ->orWhere('failed_at', '<=', now()->subMinutes(15));
            })
            ->orderBy('created_at')
            ->limit(100)
            ->pluck('id')
            ->each(function (string $id) use ($store, $queueConnection, $queue): void {
                $store->queue(
                    FlareiaOutbox::outboxQuery()->getModel()->newFromBuilder(['id' => $id]),
                    $queueConnection !== '' ? $queueConnection : null,
                    $queue !== '' ? $queue : null,
                );
            });

        return self::SUCCESS;
    }
}
