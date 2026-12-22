# mcp — Server

## Request flow

1. `AddonRoutingMiddleware::of(McpAddon::ID)` of `blackcube/dboard` answers `404` while the add-on is inactive, before any other middleware of the route (`config/routes.php:35`); active means declared and a row in the dcore `addons` table (`AddonService::isActive()`).
2. `Middlewares\Locale` sets the translator locale to the `locale` param (`src/Middlewares/Locale.php:35-40`).
3. `Middlewares\Authentication` wraps the SDK `AuthorizationMiddleware` with `AuthorizationTokenValidator` and the resource metadata of the request; a refused request answers `401` / `403` with the `WWW-Authenticate` hint pointing at the metadata document (`src/Middlewares/Authentication.php:38-42`).
4. `Handlers\Mcp` refuses a missing Yii cache or an `ArrayCache` handler with a `RuntimeException` (an error 500), reads the `AccessToken` request attribute for the granted scopes, builds the transport middleware stack (`CorsMiddleware`, `DnsRebindingProtectionMiddleware` on `allowedHosts`, the request host when the param is empty), creates the `StreamableHttpTransport` and runs the server built by `McpServerFactory` (`src/Handlers/Mcp.php:59-94`).

## Authentication (`src/Services/AuthorizationTokenValidator.php`)

| Credential | Detection | Check | Claims attached |
|---|---|---|---|
| dboard access token | two `.` in the Bearer (`:38`, `:47`) | `AccessTokenValidator::validate($token, 'mcp')` of `blackcube/dboard`: signature, `iss` = `aud` = `mcp`, not expired, active administrator; permissions = granted scopes ∩ permissions held now (`:56-68`) | `mcp.administratorId`, `mcp.administratorName` |
| MCP key | anything else | `ApiKey` by `ApiKeyToken::hash()`, not revoked, `dateExpire` in the future; `dateLastUse` refreshed (`:70-86`, `:109-120`) | `mcp.keyId`, `mcp.keyName` |

Both go through `allow()`: without `MCP:CONNECT` → `forbidden('insufficient_scope')`, else `AuthorizationResult::allow(new AccessToken($permissions, $claims))` (`:92-107`).

## Resource metadata (`src/Services/ResourceMetadataFactory.php`)

`fromRequest()` builds the RFC 9728 document from the request scheme and authority: `resource` = base URL + `endpoint`, `authorization_servers` = base URL + dboard `routePrefix` + `/oauth/mcp`, `scopes_supported` = `McpAddon::getScopes()` (`:40-51`). Served by `Handlers\ResourceMetadata` through the SDK `ProtectedResourceMetadataHandler` (`src/Handlers/ResourceMetadata.php:38-46`) at `/.well-known/oauth-protected-resource<endpoint>` (`METADATA_PATH`, `:31`), behind the same `AddonRoutingMiddleware` (`config/routes.php:41`): `404` while the add-on is inactive. An OAuth2 client reads it, registers itself on the dboard population and sends the administrator to the consent screen (`blackcube/dboard` `llm-doc/addons.md`).

## Server factory (`src/Mcp/Server/McpServerFactory.php`)

`create(Yiisoft\Cache\CacheInterface $cache, array $scopes, ScopeGuard, ContainerInterface, ServerInfo): Server` (`:37-82`):

- `Server::builder()` with `ServerInfo` name and version (`config/common/di.php:27-30,55`: the `blackcube/mcp.name` param, else the `application.name` param, else `Blackcube MCP`; version `1.0.0` unless `blackcube/mcp.version`), the Yii container for tool construction, the instructions text (`:114-122`, the five rules an agent reads at `initialize`).
- Session store: `CacheSessionStore` on the Yii cache of the host (`:41`); `Handlers\Mcp` has refused a missing cache or an `ArrayCache` handler before (`src/Handlers/Mcp.php:61-63`).
- Tools: for every class of `Registry::TOOLS`, `ScopeGuard::isGranted($scopes, $tool::PERMISSIONS)` → `addTool([$tool, 'handle'], NAME, null, description(), null, closedSchema(inputSchema()))` (`:43-64`). Tool instances come from the container, so a tool constructor takes services.
- `ToolListChangedNotifier(md5(json surface))` as event dispatcher; capabilities `tools` + `toolsListChanged` when at least one tool, `logging`, `completions`, no resources, no prompts (`:66-79`).

`CacheSessionStore` (`src/Mcp/Server/CacheSessionStore.php:27-70`): `exists` / `read` / `write` / `destroy` on the PSR-16 side of the Yii cache (`psr()`), keys `mcp.session.<uuid>`, TTL 3600 s; `gc` returns `[]` and does nothing, expiry is left to the cache TTL (`:61-63`). `ToolListChangedNotifier` (`src/Mcp/Server/ToolListChangedNotifier.php:50-81`): on each `ResponseEvent` (`dispatch`, `:50`), compares the surface fingerprint with the one stored in the session (`reconcile`, `:59`) and queues `notifications/tools/list_changed` on the session outgoing queue when it differs (`queueToolListChanged`, `:70`), so a key whose scopes changed sees its new tool list on its next request.
