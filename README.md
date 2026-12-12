# flareia/laravel-sdk

SDK Laravel para reportar exceptions, performance e logs ao [FlareIA](https://flareia.com.br).

## Instalar

```bash
composer require flareia/laravel-sdk
php artisan vendor:publish --tag=flareia-config
```

## Registar o handler

Laravel 11+ em `bootstrap/app.php`:

```php
->withExceptions(function (Exceptions $exceptions) {
    \FlareIA\Sdk\Laravel\FlareIA::handles($exceptions);
})
```

## Verificar

```bash
php artisan flareia:test
```

Defina `FLAREIA_API_KEY` no `.env`.

Traces, logs e eventos de segurança enfileirados são gravados em `flareia_outbox`. A fila recebe só o id da linha; o worker lê o JSON e faz o POST. A migration entra sozinha no `php artisan migrate`. Com tenancy, a tabela fica na conexão central (`tenancy.database.central_connection`). Em conexões MongoDB (driver `mongodb`, com `mongodb/laravel-mongodb` instalado), o outbox usa uma collection no lugar da tabela. `flareia:dispatch-outbox` republica linhas que não chegaram à fila e corre a cada minuto pelo scheduler da aplicação.

Com o SDK ativo, eventos de segurança (Laravel) podem ser enviados ao FlareIA por defeito, sem incluir palavras-passe. Visibilidade no painel e privacidade: [documentação de segurança](https://flareia.com.br/docs/produto/seguranca-laravel).

Documentação completa: [flareia.com.br/docs/sdks/laravel](https://flareia.com.br/docs/sdks/laravel).

## Desenvolvimento

```bash
composer config repositories.flareia-php path ../flareia-php-sdk
composer install
composer test
```

Remova o repositório `path` antes de publicar no Packagist; em produção use `flareia/php-sdk` do registry.
