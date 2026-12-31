# Blackcube MCP

[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)
[![Packagist Version](https://img.shields.io/packagist/v/blackcube/mcp.svg)](https://packagist.org/packages/blackcube/mcp)

MCP server for Blackcube CMS: an AI agent creates and edits content, under the permissions of the admin panel.

It exposes the content administration operations of the Blackcube ecosystem, on top of [`blackcube/dcore`](https://github.com/blackcubeio/dcore). Opaque MCP keys or OAuth2 access tokens issued by the dboard authorization server, tools gated on dboard permissions, Streamable HTTP transport served by a PSR-15 handler, the action of the endpoint route.

You generate an MCP key, or let an LLM client register itself and ask an administrator for consent; then the agent drives the content tree, blocs, taxonomy and discoverability through `dcore` — no parallel data path, no business logic duplicated.

## Where mcp sits

```
┌──────────────────────┐
│ mcp ← you are here    │
│ MCP server            │
└───────────┬──────────┘
            ↓
   ┌──────────────────┐
   │      dboard      │
   │ (rights, OAuth2) │
   └────────┬─────────┘
            ↓
       ┌──────────┐
       │  dcore   │
       │ (data)   │
       └──────────┘
            ↓
            DB
```

## Requirements

- PHP 8.2+
- A Yii3 application with [`blackcube/dboard`](https://github.com/blackcubeio/dboard) configured
- A persistent cache, see the Quickstart

## Getting started

mcp is not used alone. The [Yii3](https://github.com/blackcubeio/starter) starter requires dboard and this package.

## Authentication

Two credentials open the server, both carrying dboard permissions:

- an opaque MCP key, generated in the dboard "MCP keys" screen or in the console, for the agents you run yourself;
- an OAuth2 access token issued by the dboard authorization server, for LLM clients: the client registers itself (RFC 7591), sends the administrator to the consent screen (authorization code + PKCE), and receives a token bounded by the permissions that administrator holds. The bound is checked again on every request: a right lost in dboard is lost on the server at once.

The server publishes its protected resource metadata (RFC 9728) under `/.well-known/oauth-protected-resource` followed by the endpoint path, and points at `/dboard/oauth/mcp`, its population on the dboard side. Each tool declares the dboard permissions it gates on (`PERMISSIONS`), and `MCP:CONNECT` is required for any credential.

## Quickstart

```bash
composer require blackcube/mcp
```

The package is a dcore add-on administered by dboard. Its DI, routes and parameters are merged by `yiisoft/config`, and it declares itself to dcore (`'blackcube/dcore' => ['addons' => ['mcp' => McpAddon::class]]`): the host application declares nothing about it, its migrations are played by its activation, never by `migrate:up`. The host sets its own parameters:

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

`Psr\Clock\ClockInterface` is expected from the host application (`blackcube/oauth2` provides one); the package does not bind it.

The MCP sessions live in the Yii cache of the host: `Psr\SimpleCache\CacheInterface` must be bound to a persistent handler such as `RedisCache`; without it, or on the default `ArrayCache`, the endpoint answers an error 500.

`locale` (default `en`) is set on the translator for the endpoint only: every message sent back to the client, validation errors included, stays in that locale whatever the application locale.

`allowedHosts` (default `[]`) lists the host names the endpoint answers to; any other `Host` header gets a 403. Left empty, only the host of the current request is allowed. An application usually fills it from a comma-separated environment variable (`MCP_ALLOWED_HOSTS="cms.example.com, localhost"`, split on `/\s*,\s*/`).

The endpoint and its metadata document answer 404 until the add-on is active. Activate the add-on, from the Addons screen of dboard or from the console (migrations, registry row and permissions in one go), then create a key. Scopes are dboard permissions: `MCP:CONNECT` is mandatory, the others are the permissions the tools gate on (`McpAddon::getScopes()` lists them all). The token is printed once.

```bash
php yii.php dboard:addonActivate mcp
php yii.php mcp:keyCreate --name="content agent" --scopes=MCP:CONNECT,CONTENT:VIEW
```

A base migrated under the former migration names: run `php yii.php upgrade` first, the activation then writes the registry row alone.

`tools/list` only shows the tools the key can call. A key that writes content also needs `TYPE:VIEW`, `ELASTICSCHEMA:VIEW`, `LANGUAGE:VIEW` and `HOST:VIEW`: the tool descriptions send the agent to `type.list`, `elasticSchema.list`, `language.list` and `host.list` to resolve the ids, and those tools are gated on these scopes.

`mcp:keyList`, `mcp:keyRevoke` and `mcp:keyGc` complete the console side; the dboard "MCP keys" screen does the same, rotation included.

Point the MCP client at the endpoint (Streamable HTTP) with the token as a bearer:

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

An OAuth2-capable client needs no key: it discovers the authorization server from `/.well-known/oauth-protected-resource/mcp`, registers itself and asks an administrator for consent.

From a script the transport is plain HTTP: `POST` the JSON-RPC `initialize` call to the endpoint with `Authorization: Bearer <token>`, `Content-Type: application/json` and `Accept: application/json, text/event-stream`; the response carries an `Mcp-Session-Id` header that every following call (`tools/list`, `tools/call`) sends back as a request header.

```bash
curl -s -D headers.txt http://localhost:8080/mcp \
    -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
    -H 'Accept: application/json, text/event-stream' \
    --data '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-03-26","capabilities":{},"clientInfo":{"name":"probe","version":"0.1"}}}'
SESSION="$(grep -i '^mcp-session-id:' headers.txt | sed 's/^[^:]*: *//' | tr -d '\r')"
curl -s http://localhost:8080/mcp \
    -H "Authorization: Bearer $TOKEN" -H "Mcp-Session-Id: $SESSION" -H 'Content-Type: application/json' \
    -H 'Accept: application/json, text/event-stream' \
    --data '{"jsonrpc":"2.0","id":2,"method":"tools/list","params":{}}'
```

## Documentation

- [Overview](docs/index.md)
- [Installation](docs/installation.md) — requirements, persistent cache, activation
- [Server](docs/server.md) — the endpoint, from the HTTP request to the MCP server that answers it
- [Tools](docs/tools.md) — the tools of the server, what they expect
- [Keys and add-on](docs/keys.md) — MCP keys, their permissions, their expiration
- [Integration](docs/integration.md) — what the package brings to the host application, what stays with the host
- [Extension](docs/extension.md) — what the host can change
- [llm-doc/](llm-doc/index.md) for LLMs

## Tests

```bash
vendor/bin/codecept run
```

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).

## Author

Philippe Gaultier <philippe@blackcube.io>
