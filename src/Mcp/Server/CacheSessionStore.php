<?php

declare(strict_types=1);

/**
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Mcp\Mcp\Server;

use Mcp\Server\Session\SessionStoreInterface;
use Symfony\Component\Uid\Uuid;
use Yiisoft\Cache\CacheInterface;

/**
 * MCP session store backed by the Yii cache of the host.
 *
 * Persists sessions across PHP-FPM requests in the persistent cache the host
 * configures (e.g. Redis); expiration is handled by the cache TTL.
 *
 * @copyright 2010-2026 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class CacheSessionStore implements SessionStoreInterface
{
    private const PREFIX = 'mcp.session.';

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly int $ttl = 3600,
    ) {}

    public function exists(Uuid $id): bool
    {
        return $this->cache->psr()->has($this->key($id));
    }

    public function read(Uuid $id): string|false
    {
        $sessionData = $this->cache->psr()->get($this->key($id));

        return is_string($sessionData) === true ? $sessionData : false;
    }

    public function write(Uuid $id, string $sessionData): bool
    {
        return $this->cache->psr()->set($this->key($id), $sessionData, $this->ttl);
    }

    public function destroy(Uuid $id): bool
    {
        return $this->cache->psr()->delete($this->key($id));
    }

    /**
     * @return Uuid[]
     */
    public function gc(): array
    {
        return [];
    }

    private function key(Uuid $id): string
    {
        return self::PREFIX . $id->toRfc4122();
    }
}
