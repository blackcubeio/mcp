# Extension

What the host can change, by configuration or by code, and what is fixed.

## By configuration

| Point | Where | Effect |
|---|---|---|
| Endpoint path, locale, TTLs, allowed hosts, server name and version | The `blackcube/mcp` params of the host | See [installation.md](installation.md#parameters) |
| Session storage | `Psr\SimpleCache\CacheInterface` in the host DI | Any persistent PSR-16 handler shared by the workers: Redis, a database… |
| HTTP client of `file.upload` | `GuzzleHttp\ClientInterface` in the host DI | Proxy, timeouts, another client implementing the interface |
| Credential validation | `Mcp\Server\Transport\Http\OAuth\AuthorizationTokenValidatorInterface` in the host DI | Another token format; `Middlewares\Authentication` uses whatever is bound |

A definition in the host DI replaces the definition of the package under the same key:

```php
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;

return [
    ClientInterface::class => [
        'class' => Client::class,
        '__construct()' => [
            'config' => ['timeout' => 10],
        ],
    ],
];
```

A replacement validator returns an `AuthorizationResult`. To keep the rules of the server, it allows only credentials
holding `MCP:CONNECT` and passes the permissions as the scopes of the `AccessToken`: the tools are filtered on them.

## By code

| Point | How | Use |
|---|---|---|
| A tool on contents or tags | Extend an abstract of `Mcp\Tools\Commons\` with its own `NAME`, `PERMISSIONS`, `TYPE` and hooks (`serializedRelations()`, `extraFieldsSchema()`, `nodeFieldsSchema()`) | Other relations or fields in the serialization or the schema |
| Element forms | `AbstractElementForm::extraFields()` / `extraRules()`; `PatchScenarioTrait` on any bridge form | Validation of new fields with patch semantics |
| Key screens | Extend `Dboard\Handlers\AbstractKeysHandler` (`getViewsAlias()`, `scopeGroups()`), bind the handler class of the package to the subclass in the host DI | Other views, other grouping of the scopes |

## Adding a tool

A tool is a class with `NAME`, `PERMISSIONS`, `description()`, `inputSchema()` and `handle()` (see
[tools.md](tools.md#anatomy-of-a-tool)). Its listing is not a configuration point: `Mcp\Tools\Registry::TOOLS` is a
constant, read directly by three places.

| Reader | Consequence for a tool outside the registry |
|---|---|
| `McpServerFactory::create()` (static) | Not registered. Registering it needs a factory of your own, called from a handler of your own bound to `Handlers\Mcp` in the host DI. `closedSchema()` and `instructions()` are private: that factory provides its own |
| `InfoService` | Absent from the tool surface of `info.model` |
| `McpAddon::getScopes()` (static) | Its permissions are published only if another tool already declares them; a key, or an OAuth2 consent, cannot carry a permission that is not published |

A tool of your own therefore declares permissions the package already publishes.

## Fixed

| Element | Reason |
|---|---|
| The `MCP:CONNECT` requirement | Checked by `AuthorizationTokenValidator` for both credentials |
| Credential detection | Two dots in the bearer: dboard access token; anything else: MCP key |
| Key token and hash | `bin2hex(random_bytes(32))`, SHA-256 |
| Addressing of contents and tags | By route (`dcore-c-N` / `dcore-t-N`), never by id |
| Complete-list semantics of `blocs` | `ElementService::update()` deletes the blocs left out |
| Closed input schemas | `additionalProperties: false` forced on every tool |
| Capabilities | Tools, logging, completions; no resources, no prompts |
| Session lifetime | 3600 seconds, the default TTL of `CacheSessionStore`, which `McpServerFactory` does not override |
| Server instructions | `McpServerFactory::instructions()`, private |
| Tree depth | Contents 99 levels, tags 2, menus 4, llm menus 3 |
