<?php

namespace FlareIA\Sdk\Laravel\Support;

/**
 * Connection that keeps the outbox readable by the queue worker.
 *
 * While a tenant is initialized, the default connection points at the tenant
 * database. The worker does not have that context, so the payload is stored
 * on the central connection when stancl/tenancy publishes one.
 */
class OutboxConnection
{
    public static function name(): string
    {
        $configured = config('flareia.outbox_connection');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $central = config('tenancy.database.central_connection');

        if (is_string($central) && $central !== '' && config("database.connections.{$central}") !== null) {
            return $central;
        }

        return (string) config('database.default');
    }
}
