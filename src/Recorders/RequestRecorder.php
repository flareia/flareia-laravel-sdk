<?php

namespace FlareIA\Sdk\Laravel\Recorders;

use FlareIA\Sdk\Spans\Span;
use FlareIA\Sdk\Tracer;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records one span per HTTP request for route-level performance metrics.
 */
class RequestRecorder
{
    /** @var list<string> */
    protected const SKIP_PATH_FRAGMENTS = [
        'telescope',
        'horizon',
        '_ignition',
        'flareia',
    ];

    public function __construct(
        private Tracer $tracer,
    ) {}

    public function register(): void
    {
        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            if ($this->shouldSkip($event->request)) {
                return;
            }

            $request = $event->request;
            /** @var Response $response */
            $response = $event->response;

            $endNano = (int) (microtime(true) * 1_000_000_000);
            $startFloat = $this->requestStartFloat($request);
            $startNano = (int) round($startFloat * 1_000_000_000);

            $route = $request->route();
            $uri = $route?->uri() ?? $this->normalizePath($request->path());
            $uri = ltrim($uri, '/');
            $name = strtoupper($request->method()).' /'.$uri;

            $action = $route?->getActionName();
            if (! is_string($action) || $action === '' || str_contains($action, 'Closure')) {
                $action = null;
            }

            $routeLabel = $route?->getName();
            if (! is_string($routeLabel) || $routeLabel === '') {
                $routeLabel = '/'.$this->normalizePath($request->path());
            }

            $status = $response->getStatusCode();

            $this->tracer->record(new Span(
                traceId: $this->tracer->currentTraceId(),
                spanId: Tracer::newSpanId(),
                parentSpanId: null,
                name: $name,
                type: 'route',
                startTimeUnixNano: $startNano,
                endTimeUnixNano: $endNano,
                attributes: array_filter([
                    'method' => $request->method(),
                    'http.status_code' => $status,
                    'route' => $routeLabel,
                    'action' => $action,
                ], fn ($value) => $value !== null),
            ));
        });
    }

    protected function shouldSkip(Request $request): bool
    {
        $path = strtolower($request->path());

        foreach (self::SKIP_PATH_FRAGMENTS as $fragment) {
            if (str_contains($path, $fragment)) {
                return true;
            }
        }

        if (str_starts_with($path, 'api/v1/traces')
            || str_starts_with($path, 'api/v1/errors')
            || str_starts_with($path, 'api/v1/security')
            || str_starts_with($path, 'api/v1/logs')) {
            return true;
        }

        return false;
    }

    protected function requestStartFloat(Request $request): float
    {
        $server = $request->server('REQUEST_TIME_FLOAT');
        if (is_numeric($server)) {
            return (float) $server;
        }

        if (defined('LARAVEL_START')) {
            return (float) LARAVEL_START;
        }

        return microtime(true);
    }

    protected function normalizePath(string $path): string
    {
        return preg_replace('/\d+/', '{id}', $path) ?: $path;
    }
}