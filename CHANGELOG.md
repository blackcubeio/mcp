# Changelog

All notable changes to this project will be documented in this file.

## [2.1.0] - 2027-01-01

### Added

- `type.create` and `type.update` take `noLanguage`, the option of a type that leaves the language of its elements
  out of the request; `type.list` returns it.

### Changed

- Requires `blackcube/dcore` `^2.1`.

## [2.0.0] - 2026-12-23

### Changed

- The major version follows the Blackcube 2.0.0 packages.
- Requires `blackcube/active-record`, `blackcube/bleet`, `blackcube/bridge-form-model`, `blackcube/dboard`,
  `blackcube/dcore`, `blackcube/handler` and `blackcube/injector` `^2.0`.
- Declares the packages its code uses and used to receive through other dependencies: `psr/clock`,
  `psr/log`, `yiisoft/data-response`, `yiisoft/html`, `yiisoft/http`, `yiisoft/router`, `yiisoft/translator`,
  `yiisoft/validator`.
- Requires `yiisoft/event-dispatcher`, which the models use through `EventsTrait`; it was only a development dependency.
- No longer requires `yiisoft/log`: the code logs through `psr/log` only.
- The sessions live in the Yii cache (`Yiisoft\Cache\CacheInterface`) of the host, on a persistent handler such as
  `RedisCache`. Without a cache, or on an `ArrayCache`, the MCP endpoint answers an error 500: the configuration is
  wrong. The fallback to a `FileCache` under `@runtime/mcp/cache` is gone, and so is `yiisoft/cache-file`.
- The dboard handlers of the keys answer with `Bleet\Enums\DialogResponseAction`, the name of the enum in
  `blackcube/bleet` (it was `DialogAction`).
- The dboard handlers of the keys implement `process(): Output`, the pipeline of `blackcube/handler` the dboard handlers
  now run.

### Documentation

- Key scopes: a key that writes content also needs `TYPE:VIEW`, `ELASTICSCHEMA:VIEW`, `LANGUAGE:VIEW` and `HOST:VIEW` for the lookup tools the descriptions point to (`README.md`, `llm-doc/keys.md`); the scripted transport (`Mcp-Session-Id` returned by `initialize`) is described in the README.

## [1.1.1] - 2026-12-03

### Changed

- The parameter tools and `info.model` say how a parameter is given per language: its name ends with a dot and the language id in upper case (`SUMMARY.FR`), as dcore reads it.

## [1.1.0] - 2026-12-02

## [1.0.4] - 2026-12-01

### Fixed

- The `Close` button of the dialog that shows a new token closes it: it carries `data-dialog="close"`, the attribute the dialog listens to, instead of `data-modal="close"`.

## [1.0.3] - 2026-11-12

### Changed

- The package declares itself to dcore as an add-on (`'blackcube/dcore' => ['addons' => ['mcp' => McpAddon::class]]` in its own params): the host no longer copies the block of callables nor lists `Blackcube\Mcp\Migrations` in its `sourceNamespaces`. `McpAddon` carries `Blackcube\Dcore\Addons\AddonInterface` (name, package, migrations namespace) and `AddonConfigureInterface` (the MCP keys screen); dboard activates it from its Addons screen or by `dboard:addonActivate mcp`, playing its migrations and its permissions.
- The endpoint and its metadata route go behind `AddonRoutingMiddleware` of dboard, like the dboard routes of the add-on: they answer 404 while the add-on is inactive.
- The migrations are named `M8` + 11 digits (`M800000010000CreateMcpKeys`, `M800000010001SeedMcpTranslations`, `M800000010002AddMissingMcpTranslations`): the type digit 8 of the add-ons. `Upgrades\RenameMigrations`, declared in `'blackcube/dcore' => 'upgrades'`, rewrites the history of an existing base through the `upgrade` command of dcore, before the activation.
- `AddMissingMcpTranslations` is revertible, with a `down()` that leaves the keys: the `down()` of the seed removes the whole category at deactivation.

## [1.0.2] - 2026-10-28

### Changed

- The key screens take the page pattern of dboard: the heading carries the create action, the list and the forms sit on a `dboard-surface`, the way back is a link above the title, the form actions stick to the foot of the screen, the main action is in the accent colour. The edit screen is titled by the key, with its number as subtitle.

### Added

- The `MCP key` translation, in the six languages.
- `AddMissingMcpTranslations`, a migration that adds to the `mcp` translation category the keys of the i18n files a base seeded earlier does not hold yet, with their translations.

## [1.0.1] - 2026-10-27

### Changed

- The key admin handlers use `Blackcube\Handler\OutputType`: dboard no longer ships its own copy; `blackcube/handler` is required.

## [1.0.0] - 2026-10-25

Initial release.
