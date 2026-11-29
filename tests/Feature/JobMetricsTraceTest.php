<?php

use FlareIA\Sdk\Laravel\Tests\TestCase;

uses(TestCase::class);

use FlareIA\Sdk\Laravel\Recorders\ErrorTimeline;
use FlareIA\Sdk\Tracer;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

it('sends job metrics without the queries executed inside the job', function () {
    Http::fake([
        '*' => Http::response(['ok' => true], 202),
    ]);

    app(Tracer::class)->flush();

    Http::fake([
        '*' => Http::response(['ok' => true], 202),
    ]);

    $job = Mockery::mock(Job::class);
    $job->shouldReceive('payload')->andReturn([]);
    $job->shouldReceive('getJobId')->andReturn('job-1');
    $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\Fiscal\\SyncNcmsJob');
    $job->shouldReceive('getQueue')->andReturn('default');

    event(new JobProcessing('database', $job));
    DB::select('select 1 as secret_value');
    event(new JobProcessed('database', $job));

    Http::assertSentCount(1);

    $body = Http::recorded()[0][0]->body();

    expect($body)->toContain('SyncNcmsJob')
        ->and($body)->toContain('messaging.destination.name')
        ->and($body)->not->toContain('secret_value')
        ->and($body)->not->toContain('db.statement');
});

it('keeps query text and bindings off the error timeline while a job runs', function () {
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('payload')->andReturn([]);
    $job->shouldReceive('getJobId')->andReturn('job-2');
    $job->shouldReceive('resolveName')->andReturn('App\\Jobs\\Fiscal\\SyncNcmsJob');
    $job->shouldReceive('getQueue')->andReturn('default');

    event(new JobProcessing('database', $job));
    DB::select('select ? as secret_value', ['token-secreto']);

    $timeline = json_encode(app(ErrorTimeline::class)->all());

    expect($timeline)->not->toContain('secret_value')
        ->and($timeline)->not->toContain('token-secreto')
        ->and($timeline)->toContain('SyncNcmsJob');

    event(new JobProcessed('database', $job));
});

it('still records queries that run outside a job', function () {
    Http::fake([
        '*' => Http::response(['ok' => true], 202),
    ]);

    DB::select('select 1 as outside_query');
    app(Tracer::class)->flush();

    Http::assertSent(fn ($request) => str_contains($request->body(), 'outside_query'));
});
