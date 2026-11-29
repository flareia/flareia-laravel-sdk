<?php

use FlareIA\Sdk\Laravel\Recorders\SecurityRecorder;
use FlareIA\Sdk\Laravel\Security\SecurityPayloadBuffer;
use FlareIA\Sdk\Laravel\Security\SecurityTransmitter;
use FlareIA\Sdk\Laravel\Support\AuthIdentifierResolver;
use FlareIA\Sdk\Laravel\Support\AuthMethodDetector;
use FlareIA\Sdk\Laravel\Tests\TestCase;
use FlareIA\Sdk\Support\PayloadCensor;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

uses(TestCase::class);

it('never includes password in security payload on failed login', function () {
    $captured = [];
    $transmitter = \Mockery::mock(SecurityTransmitter::class);
    $transmitter->shouldReceive('send')->andReturnUsing(function (array $payload) use (&$captured) {
        $captured = $payload;
    });

    config(['flareia.security.enabled' => true]);

    $request = Request::create('/login', 'POST', [
        'email' => 'attacker@evil.com',
        'password' => 'super-secret',
    ]);
    $this->app->instance('request', $request);

    $recorder = new SecurityRecorder(
        new SecurityPayloadBuffer,
        $transmitter,
        new PayloadCensor,
        new AuthIdentifierResolver,
        new AuthMethodDetector,
    );

    $recorder->register($this->app['events']);
    $this->app['events']->dispatch(new Failed('web', null, [
        'email' => 'attacker@evil.com',
        'password' => 'super-secret',
    ]));

    expect($captured)->not->toBeEmpty();
    $json = json_encode($captured);
    expect($json)->not->toContain('super-secret')
        ->and($captured['events'][0]['login_field'])->toBe('email')
        ->and($captured['events'][0]['identifier_mask'])->toBe('a***@evil.com');
});

it('records login email from the authenticated user on non-default guard', function () {
    $captured = [];
    $transmitter = \Mockery::mock(SecurityTransmitter::class);
    $transmitter->shouldReceive('send')->andReturnUsing(function (array $payload) use (&$captured) {
        $captured = $payload;
    });

    config(['flareia.security.enabled' => true]);

    $user = new class implements \Illuminate\Contracts\Auth\Authenticatable
    {
        public function getAuthIdentifierName(): string
        {
            return 'id';
        }

        public function getAuthIdentifier(): string
        {
            return '99';
        }

        public function getAuthPassword(): string
        {
            return '';
        }

        public function getAuthPasswordName(): string
        {
            return 'password';
        }

        public function getRememberToken(): ?string
        {
            return null;
        }

        public function getRememberTokenName(): string
        {
            return 'remember_token';
        }

        public function setRememberToken($value): void {}

        public function getEmail(): string
        {
            return 'admin@corp.test';
        }
    };

    $request = Request::create('/admin/dashboard', 'GET');
    $this->app->instance('request', $request);

    $recorder = new SecurityRecorder(
        new SecurityPayloadBuffer,
        $transmitter,
        new PayloadCensor,
        new AuthIdentifierResolver,
        new AuthMethodDetector,
    );

    $recorder->register($this->app['events']);
    $this->app['events']->dispatch(new Login('admin', $user, false));

    expect($captured['events'][0]['login_field'])->toBe('email')
        ->and($captured['events'][0]['identifier_mask'])->toBe('a***@corp.test')
        ->and($captured['events'][0]['guard'])->toBe('admin')
        ->and($captured['events'][0]['auth_method'])->toBe('password');
});