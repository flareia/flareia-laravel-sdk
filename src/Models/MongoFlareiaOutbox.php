<?php

namespace FlareIA\Sdk\Laravel\Models;

use MongoDB\Laravel\Eloquent\DocumentModel;

/**
 * Outbox row stored in a MongoDB collection.
 *
 * Loaded only when mongodb/laravel-mongodb is installed and the outbox
 * connection uses the mongodb driver. See FlareiaOutbox::modelClass().
 */
class MongoFlareiaOutbox extends FlareiaOutbox
{
    use DocumentModel;

    protected function casts(): array
    {
        return [
            // Span attribute keys contain dots, so keep the payload as a JSON string.
            'payload' => 'json',
            'queued_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }
}
