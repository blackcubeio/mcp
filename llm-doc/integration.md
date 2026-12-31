# mcp — Integration

## Split

- Package: the endpoint, authentication, tools, services, forms, key management (console and dboard screens), the add-on and its declaration to `blackcube/dcore`, migrations, translations.
- Application: a Yii3 application with `blackcube/dboard` configured, `Psr\Clock\ClockInterface` bound (`blackcube/oauth2` provides one; the package does not bind it, `config/common/di.php:32-34`), the Yii cache (`Yiisoft\Cache\CacheInterface`) on a persistent handler, set as `Psr\SimpleCache\CacheInterface` (`RedisCache` for instance), for the sessions: without it, or on an `ArrayCache`, the endpoint answers an error 500 (`src/Handlers/Mcp.php:61-63`, `:101-110`), the activation of the add-on.

## config-plugin (`config/configuration.php:12-20`)

| Group | File | Content |
|---|---|---|
| `params` | `config/common/params.php` | `blackcube/dcore`: `addons` `[McpAddon::ID => McpAddon::class]`, `upgrades` `[Upgrades\RenameMigrations::class]` (`:17-24`); `blackcube/mcp`: `endpoint` `/mcp`, `locale` `en`, `maxTtlDays` 180, `defaultTtlDays` 90, `allowedHosts` `[]` (`:25-31`); optional `name` and `version` for `ServerInfo` |
| `di` | `config/common/di.php` | `ClientInterface` → Guzzle `Client`, `AuthorizationTokenValidatorInterface` → `AuthorizationTokenValidator`, `ResourceMetadataFactory` (endpoint), `ApiKeyService` (TTLs), `ServerInfo`, `Mcp` (allowed hosts), `Locale` (locale), `translation.mcp` category source on the dboard `MessageSource` (`:35-80`) |
| `bootstrap` | `config/common/bootstrap.php` | `@mcp` → the package `src/` |
| `routes` | `config/routes.php` | the endpoint route and the metadata route, both behind `AddonRoutingMiddleware::of(McpAddon::ID)` of `blackcube/dboard` (`:35`, `:41`) |
| `params-console` | `config/console/params.php` | the four `mcp:key*` commands |

## Host parameters

```php
'blackcube/mcp' => ['allowedHosts' => ['cms.example.com']],
```

`allowedHosts` empty means the host of the current request only; any other `Host` header is refused by `DnsRebindingProtectionMiddleware` (`src/Handlers/Mcp.php:71-83`).

## Activation

The package declares the add-on itself (`config/common/params.php:17-24`): the application copies no `addons` block and adds no namespace to `yiisoft/db-migration.sourceNamespaces`. The add-on is activated once per base:

```bash
php yii.php dboard:addonActivate mcp
```

or the `Activate` button of the dboard Addons screen (`blackcube/dboard` `llm-doc/addons.md`). The activation plays the migrations of `McpAddon::getMigrationsNamespace()` (`src/Dboard/McpAddon.php:59`), writes the registry row and syncs the RBAC items. `php yii.php migrate:up` never plays them. Until the activation, the endpoint and its metadata route answer `404`.

| Migration | Does |
|---|---|
| `M800000010000CreateMcpKeys` | table `mcpKeys` (`:31`) |
| `M800000010001SeedMcpTranslations` | the `mcp` translations into the dboard `yii_source_message` / `yii_message` tables, skipped when those tables are absent (`:34-91`) |
| `M800000010002AddMissingMcpTranslations` | the translations added since (`:37-94`) |

The three are revertible: the deactivation plays them down (`mcpKeys` and its keys are dropped, the `mcp` translations deleted), removes the OAuth2 clients of the `mcp` population and the `MCP:*` RBAC items; the endpoint answers `404` again.

A base migrated under the former `M0…` names runs `php yii.php upgrade` first: `Upgrades\RenameMigrations` rewrites the three names in the migration history (`src/Upgrades/RenameMigrations.php:29-36`), the activation then writes the registry row alone.

## Client

```json
{"mcpServers": {"blackcube": {"type": "http", "url": "https://cms.example.com/mcp", "headers": {"Authorization": "Bearer <token>"}}}}
```

The token is an MCP key (`mcp:keyCreate` or the dboard screen) or a dboard access token obtained through the OAuth2 flow discovered from `/.well-known/oauth-protected-resource/mcp` (`README.md:60-76`).

## Tests

One Codeception suite, `Integration` (`tests/Integration.suite.yml`): one round-trip Cest per domain (`ContentRoundTripCest`, `TagRoundTripCest`, `MenuRoundTripCest`, `LlmMenuRoundTripCest`, `SlugRoundTripCest`, `XeoRefreshRoundTripCest`, `GlobalXeoRoundTripCest`, `SchemaMappingRoundTripCest`, `TypeRoundTripCest`, `ElasticSchemaRoundTripCest`, `ParameterRoundTripCest`, `HostRoundTripCest`, `LanguageRoundTripCest`, `AuthorRoundTripCest`, `FileRoundTripCest`, `MdRoundTripCest`, `TranslationRoundTripCest`), plus `ApiKeyServiceCest`, `KeyFormCest`, `InfoModelCest`, on a real MySQL database (`tests/Support/DatabaseCestTrait.php`, `ServicesCestTrait.php`); `vendor/bin/codecept run`.
