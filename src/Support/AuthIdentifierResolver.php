<?php

namespace FlareIA\Sdk\Laravel\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthIdentifierResolver
{
    /**
     * @param  array<string, mixed>  $credentials
     * @return array{0: ?string, 1: ?string}
     */
    public function fromCredentials(array $credentials): array
    {
        foreach ($this->identifierAttributes() as $key) {
            $value = $credentials[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return [$value, $key];
            }
        }

        foreach ($credentials as $key => $value) {
            if (! is_string($key) || ! is_string($value) || $value === '') {
                continue;
            }
            if (in_array(strtolower($key), ['password', 'remember'], true)) {
                continue;
            }
            if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return [$value, $key];
            }
        }

        return [null, null];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public function fromUser(?Authenticatable $user): array
    {
        if ($user === null) {
            return [null, null];
        }

        if (method_exists($user, 'getEmail')) {
            $email = $user->getEmail();
            if (is_string($email) && $email !== '') {
                return [$email, 'email'];
            }
        }

        foreach ($this->identifierAttributes() as $attribute) {
            if ($attribute === 'email') {
                continue;
            }
            if (isset($user->{$attribute}) && is_string($user->{$attribute}) && $user->{$attribute} !== '') {
                return [$user->{$attribute}, $attribute];
            }
        }

        if (method_exists($user, 'getEmailForPasswordReset')) {
            $email = $user->getEmailForPasswordReset();
            if (is_string($email) && $email !== '') {
                return [$email, 'email'];
            }
        }

        $id = $user->getAuthIdentifier();
        if ($id !== null && (string) $id !== '') {
            return [(string) $id, 'id'];
        }

        return [null, null];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    public function fromRequest(?Request $request, ?string $guard = null): array
    {
        if ($request === null) {
            return [null, null];
        }

        [$identifier, $field] = $this->fromCredentials($request->only($this->identifierAttributes()));
        if (is_string($identifier)) {
            return [$identifier, $field];
        }

        $user = $guard !== null ? $request->user($guard) : $request->user();
        if ($user === null && is_string($guard) && $guard !== '') {
            $user = Auth::guard($guard)->user();
        }

        return $this->fromUser($user);
    }

    /**
     * @return list<string>
     */
    public function identifierAttributes(): array
    {
        /** @var mixed $configured */
        $configured = config('flareia.security.identifier_attributes');
        if (is_array($configured) && $configured !== []) {
            return array_values(array_map('strval', $configured));
        }

        return ['email', 'username', 'login'];
    }
}