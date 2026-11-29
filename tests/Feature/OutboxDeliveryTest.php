<?php

use FlareIA\Sdk\Laravel\Tests\TestCase;

uses(TestCase::class);

use FlareIA\Sdk\Laravel\Jobs\DeliverFlareiaOutbox;
use FlareIA\Sdk\Laravel\Models\FlareiaOutbox;
use FlareIA\Sdk\Laravel\Support\OutboxConnection;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('delivers one outbox row at a time', function () {
    $outbox = FlareiaOutbox::query()->create([
        'endpoint' => 'https://flare.test/api/v1/traces',
        'payload' => ['resourceSpans' => []],
    ]);

    $job = new DeliverFlareiaOutbox($outbox);
    $middleware = $job->middleware();

    expect($middleware)->toHaveCount(1)
        ->and($middleware[0])->toBeInstanceOf(WithoutOverlapping::class)
        ->and($job->maxExceptions)->toBe(5)
        ->and($job->failOnTimeout)->toBeTrue()
        ->and($job->timeout)->toBeGreaterThan(30)
        ->and($job->retryUntil()->getTimestamp())->toBeGreaterThan(now()->addHour()->getTimestamp());
});

it('posts the stored json and deletes the row', function () {
    Http::fake([
        '*' => Http::response(['ok' => true], 202),
    ]);

    $outbox = FlareiaOutbox::query()->create([
        'endpoint' => 'https://flare.test/api/v1/traces',
        'payload' => ['resourceSpans' => [['span' => 'full']]],
        'queued_at' => now(),
    ]);

    $job = new DeliverFlareiaOutbox($outbox);
    $job->handle();

    Http::assertSent(function ($request) {
        return $request->url() === 'https://flare.test/api/v1/traces'
            && $request->hasHeader('x-api-token', 'test-key')
            && $request['resourceSpans'][0]['span'] === 'full';
    });

    expect(FlareiaOutbox::query()->whereKey($outbox->getKey())->exists())->toBeFalse();
});

it('keeps the row when the ingest endpoint fails', function () {
    Http::fake([
        '*' => Http::response(['error' => true], 503),
    ]);

    $outbox = FlareiaOutbox::query()->create([
        'endpoint' => 'https://flare.test/api/v1/traces',
        'payload' => ['resourceSpans' => []],
        'queued_at' => now(),
    ]);

    $job = new DeliverFlareiaOutbox($outbox);

    expect(fn () => $job->handle())->toThrow(RuntimeException::class);
    expect(FlareiaOutbox::query()->whereKey($outbox->getKey())->exists())->toBeTrue();
});

it('releases the row for another attempt after the job fails for good', function () {
    $outbox = FlareiaOutbox::query()->create([
        'endpoint' => 'https://flare.test/api/v1/traces',
        'payload' => ['resourceSpans' => []],
        'queued_at' => now(),
    ]);

    $job = new DeliverFlareiaOutbox($outbox);
    $job->failed(new RuntimeException('down'));

    $outbox->refresh();

    expect($outbox->queued_at)->toBeNull()
        ->and($outbox->failed_at)->not->toBeNull();
});

it('stores the outbox on the tenancy central connection', function () {
    $default = (string) config('database.default');

    config([
        'tenancy.database.central_connection' => 'central',
        'database.connections.central' => config("database.connections.{$default}"),
    ]);

    expect(OutboxConnection::name())->toBe('central');

    $migration = require dirname(__DIR__, 2).'/database/migrations/2026_11_28_000000_create_flareia_outbox_table.php';
    $migration->up();

    $outbox = FlareiaOutbox::query()->create([
        'endpoint' => 'https://flare.test/api/v1/logs',
        'payload' => ['resourceLogs' => []],
    ]);

    expect($outbox->getConnectionName())->toBe('central')
        ->and(FlareiaOutbox::on('central')->whereKey($outbox->getKey())->exists())->toBeTrue();
});

it('does not throw when the outbox table is missing', function () {
    Queue::fake();

    Illuminate\Support\Facades\Schema::drop('flareia_outbox');

    $sender = new class(['timeout' => 2]) extends FlareIA\Sdk\Laravel\Senders\LaravelVaporSender
    {
        protected function isConsole(): bool
        {
            return false;
        }
    };

    $sender->post('https://flare.test/api/v1/traces', 'key', ['resourceSpans' => []]);

    Queue::assertNothingPushed();
});

it('republishes rows that never reached the queue', function () {
    Queue::fake();

    $sweepSql = '';
    DB::listen(function ($query) use (&$sweepSql): void {
        if (str_contains($query->sql, 'order by')) {
            $sweepSql = $query->sql;
        }
    });

    $pending = FlareiaOutbox::query()->create([
        'endpoint' => 'https://flare.test/api/v1/traces',
        'payload' => ['resourceSpans' => [['kept' => true]]],
    ]);
    $pending->forceFill(['created_at' => now()->subMinute()])->save();

    FlareiaOutbox::query()->create([
        'endpoint' => 'https://flare.test/api/v1/traces',
        'payload' => ['resourceSpans' => []],
        'queued_at' => now(),
    ]);

    $this->artisan('flareia:dispatch-outbox')->assertSuccessful();

    Queue::assertPushed(DeliverFlareiaOutbox::class, 1);
    expect($pending->fresh()->queued_at)->not->toBeNull()
        ->and($sweepSql)->toContain('"id"')
        ->and($sweepSql)->not->toContain('payload');
});
