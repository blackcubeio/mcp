<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

use Blackcube\Mcp\Dboard\McpAddon;
use Blackcube\Mcp\Upgrades\RenameMigrations;

return [
    // The package declares itself to dcore as an add-on: dboard shows it, activates it and
    // plays its migrations. `upgrade` rewrites the history of a base migrated under the former names.
    'blackcube/dcore' => [
        'addons' => [
            McpAddon::ID => McpAddon::class,
        ],
        'upgrades' => [
            RenameMigrations::class,
        ],
    ],
    'blackcube/mcp' => [
        'endpoint' => '/mcp',
        'locale' => 'en',
        'maxTtlDays' => 180,
        'defaultTtlDays' => 90,
        'allowedHosts' => [],
    ],
];
