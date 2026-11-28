<?php

namespace FlareIA\Sdk\Laravel\Senders;

use FlareIA\Sdk\Laravel\Outbox\OutboxStore;
use FlareIA\Sdk\Laravel\Support\Configuration;
use FlareIA\Sdk\Senders\Sender;

/**
 * Queues FlareIA ingest payloads so shipping survives Lambda freeze-after-response.
 * Mirrors Spatie\LaravelFlare\Senders\LaravelVaporSender:
 * errors stay sync by default; traces, logs and security events are stored
 * in flareia_outbox and the queue receives only that row id.
 */
class LaravelVaporSender implements Sender
{
    protected string $senderClass;

    /** @var array<string, mixed> */
    protected array $senderConfig;

    protected bool $queueErrors;

    protected bool $queueTraces;

    protected bool $queueLogs;

    protected bool $queueSecurity;

    protected ?string $queue;

    protected ?string $connection;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected array $config = [],
    ) {
        $this->senderClass = $this->config['sender'] ?? LaravelHttpSender::class;
        $this->senderConfig = $this->config['sender_config'] ?? [
            'timeout' => (int) ($this->config['timeout'] ?? config('flareia.timeout', 2)),
        ];
        $this->queueErrors = Configuration::toBoolean($this->config['queue_errors'] ?? null, false);
        $this->queueTraces = Configuration::toBoolean($this->config['queue_traces'] ?? null, true);
        $this->queueLogs = Configuration::toBoolean($this->config['queue_logs'] ?? null, true);
        $this->queueSecurity = Configuration::toBoolean($this->config['queue_security'] ?? null, true);
        $this->queue = isset($this->config['queue']) ? (string) $this->config['queue'] : null;
        $this->connection = isset($this->config['connection']) ? (string) $this->config['connection'] : null;
    }

    public function post(string $endpoint, string $apiKey, array $payload): void
    {
        $shouldQueue = $this->shouldQueue($endpoint);

        if (! $shouldQueue) {
            $this->resolveInnerSender()->post($endpoint, $apiKey, $payload);

            return;
        }

        (new OutboxStore)->storeAndQueue($endpoint, $payload, $this->connection, $this->queue);
    }

    protected function shouldQueue(string $endpoint): bool
    {
        // Artisan/tests need a real HTTP round-trip, not a queued acknowledgement.
        if ($this->isConsole()) {
            return false;
        }

        return match ($this->entityType($endpoint)) {
            'errors' => $this->queueErrors,
            'traces' => $this->queueTraces,
            'logs' => $this->queueLogs,
            'security' => $this->queueSecurity,
            default => true,
        };
    }

    protected function isConsole(): bool
    {
        return app()->runningInConsole();
    }

    protected function entityType(string $endpoint): string
    {
        return match (true) {
            str_contains($endpoint, '/errors') => 'errors',
            str_contains($endpoint, '/traces') => 'traces',
            str_contains($endpoint, '/logs') => 'logs',
            str_contains($endpoint, '/security') => 'security',
            default => 'unknown',
        };
    }

    protected function resolveInnerSender(): Sender
    {
        if ($this->senderClass === LaravelHttpSender::class) {
            return new LaravelHttpSender((int) ($this->senderConfig['timeout'] ?? 2));
        }

        return new ($this->senderClass)($this->senderConfig);
    }
}
