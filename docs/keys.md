# Keys and add-on

An MCP key is an opaque credential for the agents you run yourself. It carries a fixed list of dboard permissions and
an expiration date. LLM clients that speak OAuth2 use access tokens instead (see [server.md](server.md#oauth2-clients)).

## Model

`Models\ApiKey`, table `mcpKeys`:

| Column | Content |
|---|---|
| `id` | Identifier, the number shown by `mcp:keyList` |
| `name` | Label |
| `hash` | SHA-256 of the token, unique; the token itself is never stored |
| `scopes` | JSON list of dboard permission names |
| `dateExpire` | Expiration date |
| `revoked` | `true` once revoked |
| `dateLastUse` | Updated on each accepted request |
| `dateCreate`, `dateUpdate` | Set by the model |

`Helpers\ApiKeyToken::generate()` draws the token (`bin2hex(random_bytes(32))`, 64 hexadecimal characters) and its
hash. The token is shown once, at creation or rotation, and cannot be recovered.

## Scopes

The scopes a key may carry are the ones the add-on publishes, `McpAddon::getScopes()`: `MCP:CONNECT` plus every
permission declared by a tool (see [tools.md](tools.md#catalogue)). `MCP:CONNECT` is required for the key to be
accepted; with it alone, the key reaches `info.model` and `info.stats`.

A tool is open when the key holds one of the permissions the tool declares. `CONTENT:VIEW` opens `content.list`,
`content.search`, `content.get`, `xeo.get` and `file.fetch`, for instance.

## Lifecycle

| Step | Effect |
|---|---|
| Create | Name, scopes and an optional TTL in days; without TTL, `defaultTtlDays`. Above `maxTtlDays`, or with a scope the add-on does not publish, the service throws an `InvalidArgumentException` |
| Edit | Name, scopes and expiration date; the token is unchanged. The expiration must stay within `maxTtlDays` from now |
| Rotate | A new token replaces the old one, which stops working at once; the expiration is reset to `defaultTtlDays` from now and the key is no longer revoked |
| Revoke | The token stops being accepted; the row stays |
| Garbage collection | The revoked and expired rows are deleted |

An expired or revoked key answers `401` on the endpoint.

## Service

`Services\ApiKeyService`, built with `maxTtlDays` and `defaultTtlDays`:

| Method | Returns |
|---|---|
| `create(string $name, array $scopes, ?int $ttlDays = null)` | `['token' => …, 'id' => …]` |
| `rotate(int $id, ?int $ttlDays = null)` | `['token' => …, 'id' => …]`, or `null` when the key does not exist |
| `update(int $id, string $name, array $scopes, ?string $dateExpire = null)` | `true`, or `false` when the key does not exist; an empty `$dateExpire` keeps the expiration |
| `revoke(int $id)` | `true`, or `false` when the key does not exist |
| `getKey(int $id)` | `ApiKey` or `null` |
| `getKeys(bool $includeExpired = false)` | The keys, newest first; revoked keys included |
| `getExpiredIds(array $keys)` | The ids of the given keys whose expiration is past |
| `gc()` | The number of rows deleted |

## Console commands

```bash
php yii.php mcp:keyCreate --name="content agent" --scopes=MCP:CONNECT,CONTENT:VIEW,CONTENT:UPDATE --ttl-days=30
php yii.php mcp:keyList --show-expired
php yii.php mcp:keyRevoke --id=3
php yii.php mcp:keyGc
```

| Command | Options |
|---|---|
| `mcp:keyCreate` | `--name` and `--scopes` (comma-separated) required, `--ttl-days` optional; prints the id and the token |
| `mcp:keyList` | `--show-expired` includes the expired keys; columns id, name, scopes, expires, revoked, last use |
| `mcp:keyRevoke` | `--id` required |
| `mcp:keyGc` | Prints the number of keys deleted |

## dboard add-on

`Dboard\McpAddon` (id `mcp`) implements the dcore `AddonInterface` and the dboard interfaces `RbacInterface`,
`SidebarInterface`, `RoutesInterface`, `Oauth2Interface` and `AddonConfigureInterface`. What follows exists while the
add-on is active.

| Method | Value |
|---|---|
| `getName()` / `getPackage()` | `MCP` / `blackcube/mcp`; the Addons screen shows the installed version of the package |
| `getMigrationsNamespace()` | `Blackcube\Mcp\Migrations`, played by the activation |
| `getRbac()` | `Dboard\McpRbac` |
| `getPopulation()` | `mcp`, the OAuth2 population of the server |
| `getScopes()` | `MCP:CONNECT` and the permissions of every tool of the registry |
| `getSidebar()` | An "MCP keys" entry for the holders of `MCP:VIEW` |
| `getRoutesGroup()` | The key screens, below |
| `getConfigureRoute()` | `mcp.keys`: the `Configure` button of the Addons screen opens the key list |

### Permissions

| Permission | Gives |
|---|---|
| `MCP:CONNECT` | The right to reach the server; required in every key and every access token |
| `MCP:VIEW` | The key list and the sidebar entry |
| `MCP:CREATE` | Creating a key |
| `MCP:UPDATE` | Editing and rotating a key |
| `MCP:DELETE` | Revoking a key |

The role `MCP:MANAGER` holds the five. An administrator grants an OAuth2 client only the published scopes they hold,
so an administrator who consents for an LLM client needs `MCP:CONNECT` themselves.

### dboard screens

The group `/mcp` is mounted by dboard under its route prefix (`/dboard` by default), each route behind
`JwtAuthMiddleware::withRbac()`:

| Route | Name | Permission | Handler |
|---|---|---|---|
| `GET /mcp/keys` | `mcp.keys` | `MCP:VIEW` | `Keys\Index` |
| `GET\|POST /mcp/keys/create` | `mcp.keys.create` | `MCP:CREATE` | `Keys\Create` |
| `GET\|POST /mcp/keys/{id}/edit` | `mcp.keys.edit` | `MCP:UPDATE` | `Keys\Edit` |
| `GET /mcp/keys/{id}/delete` | `mcp.keys.delete` | `MCP:DELETE` | `Keys\DeleteInit` |
| `DELETE /mcp/keys/{id}/delete` | | `MCP:DELETE` | `Keys\Delete` |
| `GET /mcp/keys/{id}/rotate` | `mcp.keys.rotate` | `MCP:UPDATE` | `Keys\RotateInit` |
| `POST /mcp/keys/{id}/rotate` | | `MCP:UPDATE` | `Keys\Rotate` |

- **List** (`Keys\Index`): every key, expired and revoked included, with its name, expiration, status (active,
  expired, revoked) and the edit, rotate and revoke buttons. The list sits in a `bleet-ajaxify` block,
  `mcp-keys-list`, that the dialogs reload.
- **Create** (`Keys\Create`): name, optional TTL in days, scopes as checkboxes grouped by role (`CONTENT`, `TAG`,
  `MCP`…). On success, a page shows the token once.
- **Edit** (`Keys\Edit`): name, expiration date and scopes; back to the list on success.
- **Revoke**: `Keys\DeleteInit` opens a confirmation modal; its form sends `DELETE` to `Keys\Delete`.
- **Rotate**: `Keys\RotateInit` opens a confirmation modal; its form sends `POST` to `Keys\Rotate`.

`Keys\Index`, `Keys\Create` and `Keys\Edit` extend `Dboard\Handlers\AbstractKeysHandler`, which injects
`ApiKeyService`, renders the views of `@mcp/Dboard/Views` inside the dboard layout and groups the published scopes by
role for the checkboxes. The forms use `Dboard\Forms\KeyForm`: scenario `create` (`name`, `ttlDays`, `scopes`) and
scenario `edit` (`name`, `dateExpire`, `scopes`); a scope outside `McpAddon::getScopes()` fails validation.

`Keys\DeleteInit` and `Keys\RotateInit` extend the dboard `AbstractPanel`. `Keys\Delete` and `Keys\Rotate` extend the
dboard `AbstractAjaxHandler`: they run the pipeline of `blackcube/handler`, whose setup loads the key of the route
(`404` when it does not exist), and implement `process(): Output`. Their JSON output answers the dialog with the
Bleet `DialogResponseAction`:

| Handler | Dialog action | Also |
|---|---|---|
| `Keys\Delete` | `DialogResponseAction::Close` | Reloads `mcp-keys-list`, success toast |
| `Keys\Rotate` | `DialogResponseAction::Keep`, with new content showing the token once | Reloads `mcp-keys-list`, success toast |

An exception in either handler answers the error toast of dboard.

## Deactivation

Deactivating the add-on drops the `mcpKeys` table: every key is lost. The OAuth2 clients registered on the `mcp`
population and the `MCP:*` RBAC items are removed, and the endpoint answers `404`.
