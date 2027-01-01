# Tools

The 68 tools of the server, what they expect, and the code behind them.

## Conventions

An agent reads these rules in the server instructions at `initialize`; the tools enforce them.

- **Start with `info.model`.** It describes every dcore entity (role, fields, relations, rules) and lists the tool
  surface, derived from the same registry as the server.
- **Contents and tags are addressed by route.** A route (`dcore-c-N` for a content, `dcore-t-N` for a tag) is an
  opaque id taken from a `list` or `search` result. Menus, llm menus, slugs, types, schemas, hosts and authors use their
  integer id; languages their ISO code; parameters their `domain` + `name` pair; schema mappings their schema pair.
- **Nothing is deleted where no `delete` verb exists.** Contents, tags, hosts, languages, schemas and authors are
  disabled with `update {active: false}`; types have no `delete` either. The verbs `delete` exist where the entries
  are cheap to rebuild: menus, llm menus, slugs without element, global SEO entries, schema mappings, parameters.
- **`blocs` is a complete list.** `content.update` and `tag.update` replace the blocs of the node with the list given:
  every existing bloc left out is deleted with its files. To change one bloc, send all of them as `content.get`
  returns them and edit that one. A bloc without `id` is created, its `elasticSchemaId` required. The `blocs` of the
  `xeo` section follow the same rule.
- **An update changes only what it receives.** The sections of `content.update` / `tag.update` (`content`, `data`,
  `slug`, `sitemap`, `xeo`, `blocs`) are applied only when given, in one transaction; a failure rolls everything back.
  Within a section, a field left out keeps its value. The other `update` tools follow the same rule.
- **Files travel as references.** A file field read from the server holds a `@blfs/…` path. `file.fetch` returns the
  file behind it; `file.upload` takes base64 bytes or a URL and returns a `@bltmp/…` reference, which the next
  `content.update` / `tag.update` moves to its permanent `@blfs/…` location.
- **Input schemas are closed.** An argument the tool does not declare is refused.
- **Errors come back as tool errors.** A route that does not resolve, an entity not found or a validation failure
  answers a `CallToolResult` flagged as an error. Validation messages are translated in the `locale` param.

## Catalogue

A tool is exposed when the credential holds one of its permissions. Arguments marked `*` are required.

### Info

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `info.model` | `MCP:CONNECT` | | The dcore model and the tool surface |
| `info.stats` | `MCP:CONNECT` | | Counts of contents, tags, slugs, navigation and referentials |

### Contents and tags

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `content.list` | `CONTENT:VIEW` | `route`, `mode`, `page`, `pageSize` | Tree scopes: `roots`, `children`, `descendants`, `parent`, `ancestors`, `siblings`; relative modes need a route |
| `content.search` | `CONTENT:VIEW` | `query*`, `page`, `pageSize` | Full-text search on name, elastic fields and blocs |
| `content.get` | `CONTENT:VIEW` | `route*` | The node with slug, blocs, tags, authors, translations, llm menus |
| `content.create` | `CONTENT:CREATE` | `name*`, `languageId*`, `typeId`, `elasticSchemaId`, `active`, `dateStart`, `dateEnd`, `targetRoute`, `mode` | A bare node, a root or placed `before`, `into` or `after` the target |
| `content.update` | `CONTENT:UPDATE` | `route*`, `content`, `data`, `slug`, `sitemap`, `xeo`, `blocs` | Sections applied in one transaction |
| `content.move` | `CONTENT:UPDATE` | `route*`, `targetRoute*`, `mode*` | Moves the node with its subtree; the route is unchanged |
| `content.tag` | `CONTENT:UPDATE` | `route*`, `tags*` | Replaces the tags of the content (level-2 tags, by route; `[]` clears) |
| `tag.list` | `TAG:VIEW` | `route`, `mode`, `page`, `pageSize` | As `content.list` |
| `tag.search` | `TAG:VIEW` | `query*`, `page`, `pageSize` | As `content.search` |
| `tag.get` | `TAG:VIEW` | `route*` | The node with slug, blocs, authors, translations, llm menus |
| `tag.create` | `TAG:CREATE` | `name*`, `languageId*`, `typeId`, `elasticSchemaId`, `active`, `targetRoute`, `mode` | As `content.create` |
| `tag.update` | `TAG:UPDATE` | `route*`, `content`, `data`, `slug`, `sitemap`, `xeo`, `blocs` | As `content.update` |
| `tag.move` | `TAG:UPDATE` | `route*`, `targetRoute*`, `mode*` | As `content.move` |
| `tag.content` | `TAG:UPDATE` | `route*`, `contents*` | Replaces the contents of a level-2 tag (by route; `[]` detaches all) |

The content tree is capped at 99 levels, the tag tree at 2 (groups, then tags).

### Translations

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `translation.link` | `CONTENT:UPDATE` or `TAG:UPDATE` | `route*`, `targetRoute*` | Links two elements of the same type as language variants of one group |
| `translation.unlink` | `CONTENT:UPDATE` or `TAG:UPDATE` | `route*`, `targetRoute` | Detaches the element, or the `targetRoute` variant, from its group |

### Markdown

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `md.export` | `IA:EXPORT` | `route*`, `prompt` | A content or tag as authorable markdown: front matter, dictionaries of the allowed blocs, current content |
| `md.import` | `IA:IMPORT` | `route*`, `markdown*` | Replaces the page data and the blocs from that format, in one transaction; unknown blocks are reported as warnings |

### SEO

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `xeo.get` | `CONTENT:VIEW` or `TAG:VIEW` | `route*` | The SEO metadata and the sitemap entry of the element slug |
| `xeo.refresh` | `CONTENT:UPDATE` or `TAG:UPDATE` | `route*` | Rebuilds the xeo blocs from the schema mappings |
| `globalXeo.list` | `XEO:VIEW` | `hostId` | One entry per host and kind (`Organization`, `WebSite`, `Robots`, `Sitemap`) |
| `globalXeo.get` | `XEO:VIEW` | `hostId*`, `kind*` | The entry with its schema and data |
| `globalXeo.set` | `XEO:UPDATE` | `hostId*`, `kind*`, `name`, `data`, `active` | Creates or updates the entry |
| `globalXeo.delete` | `XEO:DELETE` | `hostId*`, `kind*` | Deletes the entry |
| `schemaMapping.list` | `XEO:VIEW` | | Which xeo schema is fed by which regular schema, with the field map |
| `schemaMapping.create` | `XEO:CREATE` | `regularElasticSchemaId*`, `xeoElasticSchemaId*`, `mapping*` | Creates a mapping |
| `schemaMapping.update` | `XEO:UPDATE` | `regularElasticSchemaId*`, `xeoElasticSchemaId*`, `mapping*` | Replaces the field map |
| `schemaMapping.delete` | `XEO:DELETE` | `regularElasticSchemaId*`, `xeoElasticSchemaId*` | Deletes a mapping |

### Navigation

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `menu.list` | `MENU:VIEW` | `languageId`, `hostId` | The menu tree in order, each item with its level |
| `menu.get` | `MENU:VIEW` | `id*` | One menu node |
| `menu.create` | `MENU:CREATE` | `name*`, `languageId*`, `hostId`, `route`, `queryString`, `active`, `targetId`, `mode` | A root, or placed relative to `targetId` |
| `menu.update` | `MENU:UPDATE` | `id*`, `name`, `languageId`, `hostId`, `route`, `queryString`, `active` | Changes the given fields |
| `menu.move` | `MENU:UPDATE` | `id*`, `targetId*`, `mode*` | Moves the node with its subtree |
| `menu.delete` | `MENU:DELETE` | `id*` | Deletes a node without children |
| `llmMenu.list` | `LLMMENU:VIEW` | | The `llms.txt` tree in order |
| `llmMenu.get` | `LLMMENU:VIEW` | `id*` | One node, with the route of the referenced element |
| `llmMenu.create` | `LLMMENU:CREATE` | `name*`, `description`, `route`, `targetId`, `mode` | A root, or placed relative to `targetId` |
| `llmMenu.update` | `LLMMENU:UPDATE` | `id*`, `name`, `description`, `route` | Changes the given fields; an empty `route` clears the reference |
| `llmMenu.move` | `LLMMENU:UPDATE` | `id*`, `targetId*`, `mode*` | Moves the node with its subtree |
| `llmMenu.delete` | `LLMMENU:DELETE` | `id*` | Deletes a node without children |

The menu tree is capped at 4 levels, the llm menu tree at 3 (root, category, data).

### Slugs

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `slug.list` | `SLUG:VIEW` | `hostId`, `kind`, `page`, `pageSize` | Slugs by kind: `element`, `redirect`, `orphan` |
| `slug.get` | `SLUG:VIEW` | `id*` | One slug, with the route of its element when any |
| `slug.create` | `SLUG:CREATE` | `path*`, `targetUrl*`, `httpCode`, `hostId`, `active` | A redirect slug; element slugs are written through `content.update` / `tag.update` |
| `slug.update` | `SLUG:UPDATE` | `id*`, `path`, `targetUrl`, `httpCode`, `hostId`, `active` | Changes the given fields; an element slug cannot become a redirect |
| `slug.delete` | `SLUG:DELETE` | `id*` | Deletes a redirect or orphan slug, refused on an element slug |

### Files

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `file.fetch` | `CONTENT:VIEW` or `TAG:VIEW` | `ref*` | The file behind a `@blfs/…` reference: image, audio, or a base64 resource |
| `file.upload` | `CONTENT:UPDATE` or `TAG:UPDATE` | `filename*`, `content`, `url` | Stores base64 bytes or a downloaded URL, returns a `@bltmp/…` reference |

### Referentials

| Tool | Permission | Arguments | Does |
|---|---|---|---|
| `type.list` | `TYPE:VIEW` | | The page types with their allowed schemas |
| `type.create` | `TYPE:CREATE` | `name*`, `handler`, `contentAllowed`, `tagAllowed`, `noLanguage`, `elasticSchemas` | Creates a type |
| `type.update` | `TYPE:UPDATE` | `id*`, `name`, `contentAllowed`, `tagAllowed`, `noLanguage`, `elasticSchemas` | Changes the given fields; `elasticSchemas` replaces the list |
| `elasticSchema.list` | `ELASTICSCHEMA:VIEW` | `kind`, `id` | Schemas filtered by kind (`common`, `page`, `bloc`, `xeo`) or id |
| `elasticSchema.create` | `ELASTICSCHEMA:CREATE` | `name*`, `kind`, `schema`, `view`, `mdMapping`, `active` | Creates a schema |
| `elasticSchema.update` | `ELASTICSCHEMA:UPDATE` | `id*`, `name`, `kind`, `schema`, `view`, `mdMapping`, `active` | Changes the given fields |
| `parameter.list` | `PARAMETER:VIEW` | | The global parameters |
| `parameter.create` | `PARAMETER:CREATE` | `domain*`, `name*`, `value` | Creates a parameter |
| `parameter.update` | `PARAMETER:UPDATE` | `domain*`, `name*`, `value` | Changes its value |
| `parameter.delete` | `PARAMETER:DELETE` | `domain*`, `name*` | Deletes it |
| `host.list` | `HOST:VIEW` | | The served hosts |
| `host.create` | `HOST:CREATE` | `name*`, `siteName`, `siteAlternateName`, `siteDescription`, `active` | Creates a host |
| `host.update` | `HOST:UPDATE` | `id*`, `name`, `active`, `siteName`, `siteAlternateName`, `siteDescription` | Changes the given fields |
| `language.list` | `LANGUAGE:VIEW` | | The site languages |
| `language.create` | `LANGUAGE:CREATE` | `id*`, `name*`, `main`, `active` | Creates a language, `id` being its ISO code |
| `language.update` | `LANGUAGE:UPDATE` | `id*`, `name`, `main`, `active` | Changes the given fields |
| `author.list` | `AUTHOR:VIEW` | | The authors |
| `author.create` | `AUTHOR:CREATE` | `firstname*`, `lastname*`, `email`, `jobTitle`, `worksFor`, `knowsAbout`, `sameAs`, `url`, `image`, `active` | Creates an author |
| `author.update` | `AUTHOR:UPDATE` | `id*` and the fields of `author.create` | Changes the given fields |

## Anatomy of a tool

A tool is a class with:

| Member | Role |
|---|---|
| `NAME` | The tool name (`content.get`) |
| `PERMISSIONS` | The dboard permissions that open it; one is enough |
| `description()` | Static, the text the agent reads in `tools/list` |
| `inputSchema()` | Static, the JSON Schema of the arguments |
| `handle(...)` | Its parameters mirror the schema; returns an array, or a `CallToolResult::error([...])` |

The server builds the tool through the container: its constructor takes services. `Mcp\Tools\Registry::TOOLS` lists
the 68 classes; the server, `info.model` and `McpAddon::getScopes()` all read that list.

Contents and tags share their tools through the abstracts of `Mcp\Tools\Commons\`; a concrete tool sets `TYPE`
(`content` or `tag`), `NAME`, `PERMISSIONS` and the hooks of its abstract.

| Abstract | `handle()` | Service |
|---|---|---|
| `AbstractIndex` | `(?route, ?mode, page = 1, pageSize = 20)` | `ElementService::list()` |
| `AbstractSearch` | `(query, page, pageSize)` | `ElementService::search()` |
| `AbstractGet` | `(route)`; hook `serializedRelations()` | `ElementService::get()` |
| `AbstractCreate` | `(name, ?typeId, ?languageId, ?elasticSchemaId, active, ?dateStart, ?dateEnd, ?targetRoute, mode)`; hook `extraFieldsSchema()` | `ElementService::create()` |
| `AbstractUpdate` | `(route, ?content, ?data, ?slug, ?sitemap, ?xeo, ?blocs)`; hook `nodeFieldsSchema()` | `ElementService::update()` |
| `AbstractMove` | `(route, targetRoute, mode)` | `ElementService::move()` |
| `AbstractTreeGet` / `AbstractTreeMove` / `AbstractTreeDelete` | `(id)`, `(id, targetId, mode)`, `(id)` | `TreeServiceInterface`: `MenuService`, `LlmMenuService` |

## Services

| Service | Role |
|---|---|
| `ElementService` | Reads and writes of contents and tags: `get()`, `getXeo()`, `list()`, `search()`, `create()`, `update()`, `refreshXeo()`, `move()`, `setContentTags()`, `setTagContents()` |
| `MenuService`, `LlmMenuService` | The two id-based trees, on `AbstractHazeltree` |
| `SlugService`, `GlobalXeoService`, `SchemaMappingService`, `TypeService`, `TranslationService` | One method per verb, arrays in and out |
| `ExportService` | The dcore `MapperService` with `FileReferenceFormatter`: file fields come back as `@blfs/…` paths, never as base64 |
| `FileUploadService` | `upload($filename, $content, $url)` into the temporary area, through `GuzzleHttp\ClientInterface` for a URL |
| `InfoService` | `getModel()`: the documentation of each entity, the fields and relations of `MapperService::describe()`, the tool surface of the registry |

The services return plain arrays or `null`; the tools turn `null` into an error.

## Forms

The writes go through the `blackcube/bridge-form-model` forms of `Models\Forms\`: `ContentForm` and `TagForm` on
`AbstractElementForm`, and `BlocForm`, `XeoForm`, `SlugForm`, `SitemapForm`, `MenuForm`, `LlmMenuForm`, `HostForm`,
`LanguageForm`, `TypeForm`, `ElasticSchemaForm`, `SchemaSchemaForm`, `GlobalXeoForm`, `ParameterForm`, `AuthorForm`,
`HazeltreeReorderForm`.

`Traits\PatchScenarioTrait::setPatchFields()` restricts validation and population to the fields present in the input,
within the current scenario: an update never blanks a field it did not receive. `Helpers\ElasticFormHelper` loads the
`data` of a node, or of a global SEO entry, over its current values and validates it against its elastic schema.
