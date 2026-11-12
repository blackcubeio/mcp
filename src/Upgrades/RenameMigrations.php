<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Mcp\Upgrades;

use Blackcube\Dcore\Upgrades\MigrationRenameUpgrade;
use Blackcube\Mcp\Migrations\M800000010000CreateMcpKeys;
use Blackcube\Mcp\Migrations\M800000010001SeedMcpTranslations;
use Blackcube\Mcp\Migrations\M800000010002AddMissingMcpTranslations;

/**
 * The migrations of the package took the type digit 8 of the add-ons (M8 + 11 digits): a base
 * migrated under the former names gets its history rewritten, and the activation of the
 * add-on then writes its registry row alone.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class RenameMigrations extends MigrationRenameUpgrade
{
    protected function getRenames(): array
    {
        return [
            'Blackcube\\Mcp\\Migrations\\M000000010000CreateMcpKeys' => M800000010000CreateMcpKeys::class,
            'Blackcube\\Mcp\\Migrations\\M000000010001SeedMcpTranslations' => M800000010001SeedMcpTranslations::class,
            'Blackcube\\Mcp\\Migrations\\M000000010002AddMissingMcpTranslations' => M800000010002AddMissingMcpTranslations::class,
        ];
    }
}
