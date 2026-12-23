# Server

The endpoint, from the HTTP request to the MCP server that answers it.

## Request flow

1. **`AddonRoutingMiddleware::of('mcp')`** (`blackcube/dboard`) answers `404` while the add-on is inactive, before any
   other middleware of the route. Active means declared and recorded in the add-on registry of dcore.
2. **`Middlewares\Locale`** sets the translator locale to the `locale` param.
3. **`Middlewares\Authentication`** runs the `AuthorizationMiddleware` of `mcp/sdk` with the bound
   `AuthorizationTokenValidatorInterface` and the resource metadata of the request. A missing or invalid credential
   answers `401`, a credential without `MCP:CONNECT` answers `403`; both carry a `WWW-Authenticate` header pointing at
   the metadata document. An accepted credential is attached to the request as an `AccessToken`. An `OPTIONS` request
   (CORS preflight) goes through without a credential.
4. **`Handlers\Mcp`** checks the cache (see [Sessions](#sessions)), reads the scopes of the `AccessToken`, builds the
   transport middlewares (`CorsMiddleware`, `DnsRebindingProtectionMiddleware` on `allowedHosts`, or on the host of the
   request when the param is empty), creates the `StreamableHttpTransport` and runs the server built by
   `McpServerFactory`.

| Answer | Cause |
|---|---|
| `404` | The add-on `mcp` is not active |
| `400` | Malformed `Authorization: Bearer` header |
| `401` | No bearer, unknown key, revoked or expired key, invalid or expired access token |
| `403` | The credential lacks `MCP:CONNECT`, or the `Host` header is not in the allowed hosts |
| `500` | No Yii cache, or the `Psr\SimpleCache\CacheInterface` of the container is missing or an `ArrayCache` |

## Authentication

`Services\AuthorizationTokenValidator` tells the two credentials apart by their shape: a bearer with exactly two dots
is a JWT, anything else is an MCP key.

| Credential | Check | Permissions | Claims attached |
|---|---|---|---|
| dboard access token | `AccessTokenValidator::validate($token, 'mcp')` of dboard: signature, issuer and audience `mcp`, not expired, active administrator | The granted scopes the administrator still holds, computed on every request | `mcp.administratorId`, `mcp.administratorName` |
| MCP key | Looked up by the SHA-256 hash of the token, not revoked, expiration in the future; `dateLastUse` is updated | The scopes stored on the key | `mcp.keyId`, `mcp.keyName` |

Both end in the same rule: without `MCP:CONNECT` in the permissions, the request is refused with
`insufficient_scope`; otherwise the permissions become the scopes of the `AccessToken`.

A right withdrawn from an administrator in dboard is withdrawn from their tokens at the next request. A key keeps its
scopes until they are edited, the key is revoked or it expires.

## Resource metadata

`Services\ResourceMetadataFactory::fromRequest()` builds the protected resource metadata (RFC 9728) from the scheme and
authority of the request:

| Field | Value |
|---|---|
| `resource` | base URL + `endpoint` |
| `authorization_servers` | base URL + dboard `routePrefix` + `/oauth/mcp` |
| `scopes_supported` | `McpAddon::getScopes()`: `MCP:CONNECT` and every permission a tool declares |

`Handlers\ResourceMetadata` serves it through the `ProtectedResourceMetadataHandler` of `mcp/sdk` at
`/.well-known/oauth-protected-resource<endpoint>`, `/.well-known/oauth-protected-resource/mcp` with the default
endpoint. The same document feeds the `WWW-Authenticate` hint of a refused request.

## OAuth2 clients

dboard is the authorization server of the `mcp` population while the add-on is active (see the `docs/addons.md` of
`blackcube/dboard`). With the default route prefix:

| Route | Role |
|---|---|
| `GET /.well-known/oauth-authorization-server/dboard/oauth/mcp` | Authorization server metadata (RFC 8414) |
| `POST /dboard/oauth/mcp/register` | Dynamic client registration (RFC 7591), public clients |
| `GET\|POST /dboard/oauth/mcp/authorize` | Consent screen: the published scopes the administrator holds |
| `POST /dboard/oauth/mcp/token` | Authorization code with PKCE, or refresh token, exchanged for tokens |

The client reads the resource metadata, registers itself, sends the administrator to the consent screen and calls the
endpoint with the access token it receives.

## Server construction

`McpServerFactory::create()` builds a server for each request:

- **Identity**: the name and version of `ServerInfo`.
- **Container**: the Yii container, so a tool is built by the container and its constructor takes services.
- **Instructions**: a short text the agent receives at `initialize`: start with `info.model`, routes are opaque ids,
  `@store/path/file.ext` values are file references, nothing is deleted where no `delete` verb exists, the typical
  write flow, with the rule that the `blocs` list is complete.
- **Tools**: every class of `Mcp\Tools\Registry::TOOLS` whose `PERMISSIONS` intersect the scopes of the credential
  (`ScopeGuard::isGranted()`: one permission is enough). `tools/list` therefore returns the authorized surface only.
- **Closed schemas**: `additionalProperties: false` is set on every object of every input schema. An argument with a
  wrong name is refused instead of being dropped silently.
- **Capabilities**: `tools` and `toolsListChanged` when at least one tool is granted, `logging`, `completions`; no
  resources, no prompts.

## Sessions

`CacheSessionStore` keeps the sessions in the `Yiisoft\Cache\CacheInterface` of the host, through its PSR-16 side
(`psr()`), under `mcp.session.<uuid>`, with a TTL of 3600 seconds. Its `gc()` does nothing: expiry is left to the cache.

`Handlers\Mcp` refuses to run without a persistent cache: when `Yiisoft\Cache\CacheInterface` was not injected, or
when the `Psr\SimpleCache\CacheInterface` of the container is missing or is an `ArrayCache` (the default of
`yiisoft/cache`), it throws a `RuntimeException` and the request ends in an error 500. Bind
`Psr\SimpleCache\CacheInterface` to a handler shared by the workers, such as `RedisCache`.

## Tool list notifications

The server has no open stream to push a message on its own. `ToolListChangedNotifier`, the event dispatcher of the
server, keeps a fingerprint of the tool surface (names, descriptions and input schemas) in the session. On each response, when the
current fingerprint differs from the stored one, it queues a `notifications/tools/list_changed` notification that
leaves with the response. A key whose scopes were edited, or an administrator whose permissions changed, gets the
notification on the next request and the client reloads `tools/list` without opening a new session.
