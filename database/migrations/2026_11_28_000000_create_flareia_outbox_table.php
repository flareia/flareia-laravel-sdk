<?php

use FlareIA\Sdk\Laravel\Support\OutboxConnection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = OutboxConnection::name();

        Schema::connection($connection)->create('flareia_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary()->comment('Identificador enviado na fila no lugar do payload');
            $table->string('endpoint', 2048)->comment('URL de ingestão do FlareIA para este payload');
            $table->json('payload')->comment('Corpo JSON completo enviado à API do FlareIA');
            $table->timestamp('queued_at')->nullable()->comment('Momento em que o id foi publicado na fila');
            $table->timestamp('failed_at')->nullable()->comment('Momento da última falha de entrega após esgotar as tentativas');
            $table->timestamps();

            $table->index('queued_at');
            $table->index('failed_at');
        });
    }

    public function down(): void
    {
        Schema::connection(OutboxConnection::name())->dropIfExists('flareia_outbox');
    }
};
