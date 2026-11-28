<?php

namespace FlareIA\Sdk\Laravel\Models;

use FlareIA\Sdk\Laravel\Support\OutboxConnection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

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
