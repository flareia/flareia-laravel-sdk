<?php

namespace FlareIA\Sdk\Laravel\Models;

use FlareIA\Sdk\Laravel\Support\OutboxConnection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use MongoDB\Laravel\Eloquent\DocumentModel;

class FlareiaOutbox extends Model
{
    use HasUuids;

    protected $table = 'flareia_outbox';

    protected $fillable = [
        'endpoint',
        'payload',
        'queued_at',
        'failed_at',
    ];

    /**
     * Model class for the outbox connection.
     *
     * A plain Eloquent model on a MongoDB connection builds SQL queries and
     * fails for lack of a PDO, so MongoDB connections get a document model.
     *
     * @return class-string<FlareiaOutbox>
     */
    public static function modelClass(): string
    {
        $driver = config('database.connections.'.OutboxConnection::name().'.driver');

        if ($driver === 'mongodb' && trait_exists(DocumentModel::class)) {
            return MongoFlareiaOutbox::class;
        }

        return self::class;
    }

    /**
     * Query on the model that matches the outbox connection.
     *
     * @return Builder<FlareiaOutbox>
     */
    public static function outboxQuery(): Builder
    {
        return (static::modelClass())::query();
    }

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'queued_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function getConnectionName(): ?string
    {
        return OutboxConnection::name();
    }
}
