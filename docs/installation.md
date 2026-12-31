# Installation

## Composer

```bash
composer require blackcube/mcp
```

## Requirements

- PHP 8.2+
- A Yii3 application with [`blackcube/dboard`](https://github.com/blackcubeio/dboard) configured: its parameters, its
  migrations played, its OAuth2 keys. The package uses the dboard RBAC, its i18n tables, its add-on registry and its
  authorization server.
- `Psr\Clock\ClockInterface` bound in the container. `blackcube/oauth2` provides one; the package does not bind it, so
  that two packages binding the same interface do not clash in `yiisoft/config`.
- The Yii cache (`Yiisoft\Cache\CacheInterface`) on a persistent handler, see below.

## Persistent cache

The MCP sessions live in the Yii cache of the host, under the keys `mcp.session.<uuid>`, for one hour. An agent opens a
session at `initialize` and sends its identifier on every following request: the session must outlive the PHP request
and be shared by every worker.

`yiisoft/cache` binds `Yiisoft\Cache\CacheInterface` to `Yiisoft\Cache\Cache`, which wraps the
`Psr\SimpleCache\CacheInterface` of the container, and binds that one to `ArrayCache` by default. An `ArrayCache`
forgets everything at the end of the request. The host binds `Psr\SimpleCache\CacheInterface` to a persistent handler,
`RedisCache` of `yiisoft/cache-redis` for instance, configured as that package documents.

Before running the transport, `Handlers\Mcp` checks that `Yiisoft\Cache\CacheInterface` was injected and that the
`Psr\SimpleCache\CacheInterface` of the container exists and is not an `ArrayCache`. Otherwise it throws a
`RuntimeException` and the endpoint answers an error 500: the configuration is wrong.

## Parameters

The package declares its defaults in its own `config/common/params.php`. The host overrides the keys it needs in its
params:

```php
return [
    'blackcube/mcp' => [
        'endpoint' => '/mcp',
        'locale' => 'en',
        'maxTtlDays' => 180,
        'defaultTtlDays' => 90,
        'allowedHosts' => ['cms.example.com'],
    ],
];
```

| Key | Default | Purpose |
|---|---|---|
| `endpoint` | `/mcp` | Path of the MCP route; the metadata document is served at `/.well-known/oauth-protected-resource` followed by this path |
| `locale` | `en` | Locale set on the translator for the endpoint only: every message sent back to the agent, validation errors included, is in this locale whatever the application locale |
| `maxTtlDays` | `180` | Hard cap, in days, on the lifetime of an MCP key |
| `defaultTtlDays` | `90` | Lifetime given to a key created or rotated without an explicit TTL |
| `allowedHosts` | `[]` | Host names the endpoint answers to; any other `Host` header gets a `403`. Empty: the host of the current request only |
| `name` | not set | Server name announced at `initialize`; falls back to the `application.name` param, then to `Blackcube MCP` |
| `version` | not set | Server version announced at `initialize`; `1.0.0` when not set |

An application usually fills `allowedHosts` from an environment variable, for instance
`MCP_ALLOWED_HOSTS="cms.example.com, localhost"` split on `/\s*,\s*/`.

## Activation and migrations

The package is a dcore add-on with the id `mcp`. It declares itself in its own params
(`'blackcube/dcore' => ['addons' => ['mcp' => McpAddon::class]]`): the host copies no `addons` block and adds no
migration namespace to `yiisoft/db-migration`. `php yii.php migrate:up` plays the migrations of the host, dcore and
dboard, never the ones of this package: the activation of the add-on plays them.

The add-on is activated once per base, from the Addons screen of dboard (`Activate`) or from the console:

```bash
php yii.php dboard:addonActivate mcp
```

The activation plays the migrations of `Blackcube\Mcp\Migrations`, writes the registry row of the add-on and
synchronises the RBAC items (`MCP:*`). Until then, the endpoint and its metadata document answer `404`.

| Migration | Does |
|---|---|
| `M800000010000CreateMcpKeys` | Creates the `mcpKeys` table |
| `M800000010001SeedMcpTranslations` | Writes the `mcp` translations (de, en, es, fr, it, pt) into the dboard tables `yii_source_message` / `yii_message`; skipped when those tables are absent |
| `M800000010002AddMissingMcpTranslations` | Adds the `mcp` translations missing from a base seeded earlier |

The three migrations are revertible. Deactivating the add-on (Addons screen or `php yii.php dboard:addonDeactivate mcp`)
drops `mcpKeys` with every key, deletes the `mcp` translations, removes the OAuth2 clients registered on the `mcp`
population and the `MCP:*` RBAC items; the endpoint answers `404` again.

A base migrated under the former migration names (`M000000010000…`) has its migration history rewritten first by the
upgrade the package declares, `Blackcube\Mcp\Upgrades\RenameMigrations`. The activation then writes the registry row
alone, without replaying the migrations:

```bash
php yii.php upgrade
php yii.php dboard:addonActivate mcp
```

## First key

Create a key from the "MCP keys" screen of dboard or from the console. The scopes are dboard permission names,
`MCP:CONNECT` is mandatory. The token is printed once and cannot be recovered.

```bash
php yii.php mcp:keyCreate --name="content agent" --scopes=MCP:CONNECT,CONTENT:VIEW
```

See [keys.md](keys.md) for the lifecycle of a key and the published scopes.

## Client configuration

Point the MCP client at the endpoint, Streamable HTTP, with the token as a bearer:

```json
{
    "mcpServers": {
        "blackcube": {
            "type": "http",
            "url": "https://cms.example.com/mcp",
            "headers": {
                "Authorization": "Bearer <token>"
            }
        }
    }
}
```

A client that speaks OAuth2 needs no key: it reads `/.well-known/oauth-protected-resource/mcp`, registers itself on the
dboard authorization server and sends an administrator to the consent screen (see
[server.md](server.md#oauth2-clients)).

## Verifying the installation

1. `GET /.well-known/oauth-protected-resource/mcp` answers the metadata document: the add-on is active and the routes
   are mounted.
2. A request to the endpoint without a bearer answers `401` with a `WWW-Authenticate` header: authentication is in
   place.
3. The client connects with a key, `initialize` succeeds and `tools/list` returns the tools of its scopes. A second
   request in the same session succeeds: the cache keeps the sessions.
