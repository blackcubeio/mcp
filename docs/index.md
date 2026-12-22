# Documentation — blackcube/mcp

MCP server of the Blackcube CMS for Yii3. One Streamable HTTP endpoint, mounted as a route of the host application,
through which an agent administers the data of [`blackcube/dcore`](https://github.com/blackcubeio/dcore): content and
tag trees, blocs, menus, slugs, SEO metadata, referentials, files and markdown round trips. The writes go through the
same forms and services as the dboard screens; there is no second data path.

## What this package gives you

```
┌──────────────────────────────────────────────────────────────┐
│  MCP client (LLM agent)                                      │
│  Authorization: Bearer <MCP key | dboard access token>       │
└──────────────────────────────┬───────────────────────────────┘
                               │ GET | POST | DELETE | OPTIONS <endpoint>
┌──────────────────────────────▼───────────────────────────────┐
│  AddonRoutingMiddleware   404 while the add-on is inactive   │
│  Locale                   messages in the `locale` param     │
│  Authentication           key or token, MCP:CONNECT required │
│  Handlers\Mcp             Streamable HTTP transport          │
├──────────────────────────────────────────────────────────────┤
│  McpServerFactory         tools granted by the credential    │
│  CacheSessionStore        sessions in the Yii cache          │
├──────────────────────────────────────────────────────────────┤
│  68 tools → services and forms → blackcube/dcore             │
└──────────────────────────────────────────────────────────────┘
```

- **The endpoint**: a PSR-15 handler running the Streamable HTTP transport of `mcp/sdk`, with its RFC 9728 protected
  resource metadata document.
- **Two credentials**: an opaque MCP key, or an OAuth2 access token issued by the dboard authorization server. Both
  carry dboard permissions.
- **The tools**: 68 tools, each gated on dboard permissions. A session sees only the tools its credential is granted.
- **The keys**: a table, a service, four console commands and the "MCP keys" screens of dboard.
- **The add-on**: the package declares itself to dcore as the add-on `mcp`. dboard activates it, plays its migrations,
  adds its permissions, its sidebar entry, its screens and its OAuth2 population.

## Contents

| File | Topic |
|---|---|
| [installation.md](installation.md) | Composer install, what the host provides, the persistent cache, parameters, activation, first key, client |
| [integration.md](integration.md) | What the package wires in the host: config-plugin groups, DI bindings, routes, console, translations |
| [server.md](server.md) | Request flow, authentication, resource metadata, server construction, sessions, notifications |
| [keys.md](keys.md) | MCP keys: model, lifecycle, service, console commands, dboard add-on and screens, OAuth2 clients |
| [tools.md](tools.md) | Conventions an agent follows, the tool catalogue with permissions, abstracts, services, forms |
| [extension.md](extension.md) | What can be extended or replaced, and what cannot |

## When to read what

| You want to… | Read |
|---|---|
| Plug the server into a Yii3 application that runs dboard | [installation.md](installation.md) |
| Know which DI entries and routes the package brings | [integration.md](integration.md) |
| Understand a `401`, `403`, `404` or `500` on the endpoint | [server.md](server.md) |
| Issue, rotate or revoke a credential | [keys.md](keys.md) |
| Know what an agent can do with a given set of permissions | [tools.md](tools.md) |
| Add a tool or replace a part of the server | [extension.md](extension.md) |

## Conventions

- **Permissions are dboard permissions.** A key carries permission names (`CONTENT:VIEW`, `TAG:UPDATE`…), an access
  token carries the permissions the consenting administrator holds. `MCP:CONNECT` is required for any credential.
- **Elements are addressed by their dcore route.** Contents and tags are named `dcore-c-N` / `dcore-t-N`, never by id.
  Menus, llm menus, slugs and referentials use their integer id.
- **Files travel as references.** Reads return `@blfs/…` paths; `file.upload` returns a `@bltmp/…` reference that the
  next save moves into place.
- **Sessions need a persistent cache.** The MCP sessions live in the Yii cache of the host. Without a cache, or on an
  `ArrayCache`, the endpoint answers an error 500 (see [installation.md](installation.md#persistent-cache)).
