<?php

namespace FlareIA\Sdk\Laravel\Recorders;

use FlareIA\Sdk\Laravel\Security\SecurityPayloadBuffer;
use FlareIA\Sdk\Laravel\Security\SecurityTransmitter;
use FlareIA\Sdk\Laravel\Support\AuthIdentifierResolver;
use FlareIA\Sdk\Laravel\Support\AuthMethodDetector;
use FlareIA\Sdk\Laravel\Support\ClientIp;
use FlareIA\Sdk\Laravel\Support\SecurityIdentifier;
use FlareIA\Sdk\Support\PayloadCensor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;

class SecurityRecorder
{
    /** @var list<class-string> */
    protected array $optionalListeners = [];

    public function __construct(
        protected SecurityPayloadBuffer $buffer,
        protected SecurityTransmitter $transmitter,
        protected PayloadCensor $censor,
        protected AuthIdentifierResolver $identifierResolver,
        protected AuthMethodDetector $authMethodDetector,
    ) {}

    public function register(Dispatcher $events): void
    {
        $events->listen(Failed::class, function (Failed $e): void {
            $credentials = is_array($e->credentials) ? $e->credentials : [];
            [$identifier, $loginField] = $this->identifierResolver->fromCredentials($credentials);

            if ($identifier === null) {
                $request = request();
                if ($request !== null) {
                    [$identifier, $loginField] = $this->identifierResolver->fromRequest($request, $e->guard);
                }
            }

            $this->recordAuthEvent(
                'auth.failed',
                is_string($identifier) ? $identifier : null,
                $loginField,
                $e->guard,
            );
        });

        $events->listen(Login::class, function (Login $e): void {
            [$identifier, $loginField] = $this->identifierResolver->fromUser($e->user);
            if ($identifier === null) {
                [$identifier, $loginField] = $this->identifierResolver->fromRequest(request(), $e->guard);
            }

            $this->recordAuthEvent(
                'auth.login',
                $identifier,
                $loginField,
                $e->guard,
                $e->user,
            );
        });

        $events->listen(Logout::class, function (Logout $e): void {
            [$identifier, $loginField] = $this->identifierResolver->fromUser($e->user);
            if ($identifier === null) {
                [$identifier, $loginField] = $this->identifierResolver->fromRequest(request(), $e->guard);
            }

            $this->recordAuthEvent(
                'auth.logout',
                $identifier,
                $loginField,
                $e->guard,
                $e->user,
            );
        });

        $events->listen(Lockout::class, fn () => $this->recordAuthEvent(
            'auth.lockout',
            ...$this->lockoutIdentity(),
        ));

        $events->listen(PasswordReset::class, function (PasswordReset $e): void {
            [$identifier] = $this->identifierResolver->fromUser($e->user);
            $identifier ??= $e->user->getEmailForPasswordReset() ?? null;

            $this->recordAuthEvent(
                'auth.password_reset',
                is_string($identifier) ? $identifier : null,
                is_string($identifier) ? 'email' : null,
            );
        });

        $events->listen(Registered::class, function (Registered $e): void {
            [$identifier, $loginField] = $this->identifierResolver->fromUser($e->user);

            $this->recordAuthEvent('auth.registered', $identifier, $loginField);
        });

        foreach ([
            'Laravel\Fortify\Events\TwoFactorAuthenticationFailed',
            'Illuminate\Auth\Events\CurrentDeviceLogout',
            'Illuminate\Auth\Events\OtherDeviceLogout',
        ] as $class) {
            if (class_exists($class)) {
                $events->listen($class, fn () => $this->recordAuthEvent(
                    $this->typeFromClass($class),
                    ...$this->lockoutIdentity(),
                ));
            }
        }
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: null}
     */
    protected function lockoutIdentity(): array
    {
        [$identifier, $loginField] = $this->identifierResolver->fromRequest(request());

        return [is_string($identifier) ? $identifier : null, $loginField, null, null];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function recordCustom(string $type, array $context = []): void
    {
        if (! config('flareia.security.enabled', true)) {
            return;
        }

        $context = $this->censor->censorFields($context, config('flareia.censor.body_fields', []));

        unset($context['password'], $context['password_confirmation'], $context['token'], $context['secret']);
        $identifier = isset($context['identifier']) && is_string($context['identifier'])
            ? $context['identifier']
            : null;

        $loginField = isset($context['login_field']) && is_string($context['login_field'])
            ? $context['login_field']
            : null;

        $guard = isset($context['guard']) && is_string($context['guard']) ? $context['guard'] : null;
        $authMethod = isset($context['auth_method']) && is_string($context['auth_method'])
            ? $context['auth_method']
            : null;

        $event = $this->buildEvent($type, $identifier, $loginField, $guard, $authMethod);
        $this->transmitter->send(['events' => [$event], 'buckets' => []]);
    }

    protected function recordAuthEvent(
        string $type,
        ?string $identifier,
        ?string $loginField = null,
        ?string $guard = null,
        ?Authenticatable $user = null,
    ): void {
        if (! config('flareia.security.enabled', true)) {
            return;
        }

        $authMethod = $this->authMethodDetector->detect(request(), $guard, $user, $type);

        $event = $this->buildEvent($type, $identifier, $loginField, $guard, $authMethod);
        $this->buffer->pushEvent($event);
        $payload = $this->buffer->drain();
        $payload['events'] = [$event];
        $this->transmitter->send($payload);
    }

    protected function buildEvent(
        string $type,
        ?string $identifier,
        ?string $loginField = null,
        ?string $guard = null,
        ?string $authMethod = null,
    ): array {
        $request = request();
        $route = $request?->route();
        $routeName = $route?->getName();

        if ($loginField === null && $request !== null) {
            [, $loginField] = $this->identifierResolver->fromCredentials(
                $request->only($this->identifierResolver->identifierAttributes()),
            );
        }

        return [
            'type' => $type,
            'occurred_at' => now()->toIso8601String(),
            'ip' => ClientIp::fromRequest($request),
            'user_agent' => $this->shortUserAgent($request),
            'route' => $routeName ?? $this->normalizePath($request?->path()),
            'method' => $request?->method(),
            'identifier_hash' => SecurityIdentifier::hash($identifier),
            'identifier_mask' => SecurityIdentifier::mask($identifier),
            'login_field' => $loginField,
            'guard' => $guard,
            'auth_method' => $authMethod,
        ];
    }

    protected function shortUserAgent(?Request $request): ?string
    {
        $ua = $request?->userAgent();
        if ($ua === null) {
            return null;
        }

        return strlen($ua) > 200 ? substr($ua, 0, 200) : $ua;
    }

    protected function normalizePath(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        return preg_replace('/\d+/', '{id}', $path) ?: $path;
    }

    protected function typeFromClass(string $class): string
    {
        return match ($class) {
            'Laravel\Fortify\Events\TwoFactorAuthenticationFailed' => 'auth.two_factor_failed',
            'Illuminate\Auth\Events\CurrentDeviceLogout' => 'auth.logout_current_device',
            'Illuminate\Auth\Events\OtherDeviceLogout' => 'auth.logout_other_device',
            default => 'auth.custom',
        };
    }
}