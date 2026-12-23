# mcp — Keys and add-on

## MCP keys

`Models\ApiKey` (`src/Models/ApiKey.php:31`, table `mcpKeys`): `name`, `hash` (SHA-256 of the token, the token itself is never stored, `src/Helpers/ApiKeyToken.php:28-41`), `scopes` (dboard permission names), `dateExpire`, `revoked`, `dateLastUse`, `dateCreate`, `dateUpdate`.

`Services\ApiKeyService` (`src/Services/ApiKeyService.php`), wired with `maxTtlDays` and `defaultTtlDays` (`config/common/di.php:44-50`):

| Method | Effect |
|---|---|
| `create(name, scopes, ?ttlDays)` | checks the TTL cap and that every scope is published by `McpAddon::getScopes()`, generates the token, saves; returns `['token', 'id']`, the token shown once (`:40-60`) |
| `rotate(id, ?ttlDays)` | new token and hash, new expiration, `revoked` false (`:83-106`) |
| `update(id, name, scopes, ?dateExpire)` | metadata only, expiration under the cap (`:114-137`) |
| `revoke(id)` | `revoked` true (`:62-75`) |
| `getKey(id)`, `getKeys(includeExpired = false)`, `getExpiredIds(keys)` | reads (`:142-193`) |
| `gc()` | deletes revoked or expired rows (`:195-214`) |

Console (`config/console/params.php:17-24`): `mcp:keyCreate --name= --scopes=A,B [--ttl-days=]`, `mcp:keyList [--show-expired]`, `mcp:keyRevoke --id=`, `mcp:keyGc` (`src/Commands/*.php`).

`tools/list` only returns the tools whose `PERMISSIONS` the key holds. A key meant to write content (`CONTENT:VIEW`, `CONTENT:CREATE`, `CONTENT:UPDATE`, `SLUG:VIEW`, `SLUG:CREATE`) also needs `TYPE:VIEW`, `ELASTICSCHEMA:VIEW`, `LANGUAGE:VIEW` and `HOST:VIEW`: the tool descriptions point the agent to `type.list`, `elasticSchema.list`, `language.list` and `host.list` to resolve ids, and without those scopes the lookups are hidden. A revoked key answers 401 on the next request.

## dboard add-on (`src/Dboard/McpAddon.php`)

`McpAddon` (id `mcp`, `:46`) implements the dcore `AddonInterface` and the five dboard interfaces `RbacInterface`, `SidebarInterface`, `RoutesInterface`, `Oauth2Interface`, `AddonConfigureInterface` (`:44`). The package declares it under `blackcube/dcore.addons` (`config/common/params.php:17-24`); what follows exists while the add-on is active (`integration.md`, `blackcube/dboard` `llm-doc/addons.md`):

- `getName()` → `MCP`, `getPackage()` → `blackcube/mcp` (version shown on the Addons screen), `getMigrationsNamespace()` → `Blackcube\Mcp\Migrations`, played by the activation (`:49-62`).
- `getRbac()` → `McpRbac` (`MCP:CONNECT`, `MCP:CREATE`, `MCP:DELETE`, `MCP:UPDATE`, `MCP:VIEW`, role `MCP:MANAGER`, `src/Dboard/McpRbac.php:25-30`).
- `getPopulation()` → `mcp`; `getScopes()` → `MCP:CONNECT` plus the `PERMISSIONS` of every registered tool (`:85-94`): the scopes a client may be granted on the population and the scopes a key may carry.
- `getSidebar()` → an "MCP keys" entry for holders of `MCP:VIEW` (`:96-116`).
- `getRoutesGroup()` → `/mcp/keys` (`MCP:VIEW`), `/keys/create` (`MCP:CREATE`), `/keys/{id}/edit` (`MCP:UPDATE`), `/keys/{id}/delete` GET + DELETE (`MCP:DELETE`), `/keys/{id}/rotate` GET + POST (`MCP:UPDATE`), under the dboard prefix (`:118-169`).
- `getConfigureRoute()` → `mcp.keys` (`:64`): the `Configure` button of the Addons screen opens the keys list.

Deactivating the add-on drops `mcpKeys`: every key is lost, the OAuth2 clients registered on the `mcp` population are removed, the endpoint and its metadata route answer `404` (`server.md`).

Screens: `Dboard\Handlers\Keys\{Index,Create,Edit}` on `AbstractKeysHandler`, which injects `ApiKeyService`, renders from `@mcp/Dboard/Views` inside the dboard layout and groups the published scopes by role for the checkboxes (`src/Dboard/Handlers/AbstractKeysHandler.php:61-80`); `DeleteInit` and `RotateInit`, the confirmation modals, on the dboard `AbstractPanel`; `Delete` (revokes) and `Rotate` on the dboard `AbstractAjaxHandler`: they implement `process(): Output` of the `blackcube/handler` pipeline and answer the dialog with `Bleet\Enums\DialogResponseAction` (`Close`, `Keep` to show the new token) (`src/Dboard/Handlers/Keys/Delete.php:77-95`, `Rotate.php:81-114`); `Dboard\Forms\KeyForm` (`name`, `ttlDays`, `dateExpire`, `scopes`, scenarios create / edit).

## OAuth2 clients

An LLM client that speaks OAuth2 needs no key: `/.well-known/oauth-protected-resource<endpoint>` names the dboard population server `/dboard/oauth/mcp`; the client registers (RFC 7591), the administrator consents to a subset of the published scopes, the token is bounded by that administrator's permissions on every request (`server.md`, `blackcube/dboard` `llm-doc/addons.md`).
