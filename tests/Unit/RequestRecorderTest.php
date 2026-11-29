<?php

use FlareIA\Sdk\Laravel\Recorders\RequestRecorder;
use FlareIA\Sdk\Laravel\Tests\TestCase;
use FlareIA\Sdk\Spans\Span;
use FlareIA\Sdk\Tracer;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

uses(TestCase::class);

it('records a route span with stable uri and status on request handled', function () {
  $recorded = [];
    $tracer = \Mockery::mock(Tracer::class);
    $tracer->shouldReceive('currentTraceId')->andReturn('trace');
    $tracer->shouldReceive('record')->andReturnUsing(function (Span $span) use (&$recorded) {
        $recorded[] = $span;
    });

    config(['flareia.trace' => true, 'flareia.recorders.request' => true]);

    $recorder = new RequestRecorder($tracer);
    $recorder->register();

    $request = Request::create('/users/42', 'GET', server: ['REQUEST_TIME_FLOAT' => microtime(true) - 0.12]);
    $request->setRouteResolver(function () {
        return new Route(['GET'], 'users/{user}', ['as' => 'users.show', 'uses' => 'UserController@show']);
    });

    $this->app['events']->dispatch(new RequestHandled($request, new Response('', 404)));

    expect($recorded)->toHaveCount(1);
    $span = $recorded[0];
    expect($span->type)->toBe('route')
        ->and($span->name)->toBe('GET /users/{user}')
        ->and($span->attributes['method'])->toBe('GET')
        ->and($span->attributes['http.status_code'])->toBe(404)
        ->and($span->attributes['route'])->toBe('users.show');
});