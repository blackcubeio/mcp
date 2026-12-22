# Integration

What the package brings to the host application, and what stays with the host.

## Split

| Package | Host application |
|---|---|
| The endpoint and its metadata document, authentication, the tools, their services and forms | A Yii3 application with `blackcube/dboard` configured |
| Key management: model, service, console commands, dboard screens | `Psr\Clock\ClockInterface` bound |
| The add-on, its declaration to dcore, its RBAC, its OAuth2 population | `Psr\SimpleCache\CacheInterface` bound to a persistent handler |
| Migrations, translations, the upgrade of the migration names | The activation of the add-on, the `blackcube/mcp` params it overrides |

## config-plugin

`composer.json` points `yiisoft/config` at `config/configuration.php`:

| Group | File | Content |
|---|---|---|
| `params` | `config/common/params.php` | `blackcube/dcore`: the add-on `mcp` and the upgrade `RenameMigrations`; `blackcube/mcp`: the defaults of [installation.md](installation.md#parameters) |
| `params-console` | `config/console/params.php` | The four `mcp:key*` commands |
| `di` | `config/common/di.php` | The bindings below |
| `bootstrap` | `config/common/bootstrap.php` | The `@mcp` alias, pointing at the package `src/` |
| `routes` | `config/routes.php` | The endpoint route and the metadata route |

## DI bindings

| Service | Definition |
|---|---|
| `GuzzleHttp\ClientInterface` | `GuzzleHttp\Client`, used by `file.upload` to download a file from a URL |
| `Mcp\Server\Transport\Http\OAuth\AuthorizationTokenValidatorInterface` | `Services\AuthorizationTokenValidator`: MCP keys and dboard access tokens |
| `Services\ResourceMetadataFactory` | Built with the `endpoint` param |
| `Services\ApiKeyService` | Built with `maxTtlDays` and `defaultTtlDays` |
| `ServerInfo` | Name and version announced at `initialize`: `name` param, else `application.name`, else `Blackcube MCP`; `version` param, else `1.0.0` |
| `Handlers\Mcp` | Built with `allowedHosts` |
| `Middlewares\Locale` | Built with `locale` |
| `translation.mcp` | `CategorySource` of the category `mcp`, reading the dboard database `MessageSource`, tagged `translation.categorySource` |

`Psr\Clock\ClockInterface` is not bound by the package. `Yiisoft\Cache\CacheInterface` and
`Psr\SimpleCache\CacheInterface` come from `yiisoft/cache` and the host.

An entry of the host DI configuration replaces the entry of the package with the same key: this is how the token
validator or the HTTP client are replaced (see [extension.md](extension.md)).

## Routes

| Route | Name | Middlewares | Action |
|---|---|---|---|
| `GET\|POST\|DELETE\|OPTIONS <endpoint>` | `mcp` | `AddonRoutingMiddleware::of('mcp')`, `Locale`, `Authentication`; `CsrfTokenMiddleware` disabled | `Handlers\Mcp` |
| `GET /.well-known/oauth-protected-resource<endpoint>` | `mcp.resource-metadata` | `AddonRoutingMiddleware::of('mcp')` | `Handlers\ResourceMetadata` |

`AddonRoutingMiddleware` comes from `blackcube/dboard`: both routes answer `404` while the add-on is inactive. The key
screens are not in this file: they are the route group of the add-on, mounted by dboard under its route prefix (see
[keys.md](keys.md#dboard-screens)).

## Console commands

| Command | Purpose |
|---|---|
| `mcp:keyCreate --name= --scopes=A,B [--ttl-days=]` | Create a key and print its token once |
| `mcp:keyList [--show-expired]` | List the keys: id, name, scopes, expiration, revoked, last use |
| `mcp:keyRevoke --id=` | Revoke a key |
| `mcp:keyGc` | Delete the revoked and expired keys |

The add-on itself is handled by the dboard commands `dboard:addonList`, `dboard:addonActivate mcp`,
`dboard:addonUpdate mcp` and `dboard:addonDeactivate mcp`.

## Translations

The texts of the key screens and of the sidebar entry use the category `mcp`. The migrations seed it from
`src/i18n/<locale>/mcp.php` (de, en, es, fr, it, pt) into the dboard i18n tables, where `translation.mcp` reads it.

The texts sent to the agent are in the `locale` param: `Middlewares\Locale` sets it on the translator before
authentication runs.

## Tests

The package has one Codeception suite, `Integration`, run on a real MySQL database: round-trip tests of the tool
domains, plus the key service, the key form and `info.model`.

```bash
vendor/bin/codecept run
```
