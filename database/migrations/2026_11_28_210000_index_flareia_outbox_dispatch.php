<?php

use FlareIA\Sdk\Laravel\Support\OutboxConnection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(OutboxConnection::name())->table('flareia_outbox', function (Blueprint $table): void {
            $table->index(['queued_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection(OutboxConnection::name())->table('flareia_outbox', function (Blueprint $table): void {
            $table->dropIndex(['queued_at', 'created_at']);
        });
    }
};
