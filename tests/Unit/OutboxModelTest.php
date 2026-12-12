<?php

use FlareIA\Sdk\Laravel\Models\FlareiaOutbox;
use FlareIA\Sdk\Laravel\Models\MongoFlareiaOutbox;
use FlareIA\Sdk\Laravel\Tests\TestCase;
use MongoDB\Laravel\Eloquent\DocumentModel;

uses(TestCase::class);

it('uses the eloquent model on sql connections', function () {
    expect(FlareiaOutbox::modelClass())->toBe(FlareiaOutbox::class)
        ->and(FlareiaOutbox::outboxQuery()->getModel())->toBeInstanceOf(FlareiaOutbox::class);
});

it('uses the document model on mongodb connections', function () {
    config()->set('database.connections.mongo', ['driver' => 'mongodb']);
    config()->set('flareia.outbox_connection', 'mongo');

    $expected = trait_exists(DocumentModel::class)
        ? MongoFlareiaOutbox::class
        : FlareiaOutbox::class;

    expect(FlareiaOutbox::modelClass())->toBe($expected);
});

it('keeps the eloquent model on mongodb when laravel-mongodb is missing', function () {
    if (trait_exists(DocumentModel::class)) {
        $this->markTestSkipped('mongodb/laravel-mongodb is installed.');
    }

    config()->set('database.connections.mongo', ['driver' => 'mongodb']);
    config()->set('flareia.outbox_connection', 'mongo');

    expect(FlareiaOutbox::modelClass())->toBe(FlareiaOutbox::class);
});
