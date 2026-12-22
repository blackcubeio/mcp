<?php

declare(strict_types=1);

/**
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */

namespace Blackcube\Mcp\Handlers;

use Blackcube\Mcp\Mcp\Server\McpServerFactory;
use Blackcube\Mcp\ServerInfo;
use Blackcube\Mcp\Services\ScopeGuard;
use Mcp\Server\Authorization\AccessToken;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface as PsrCacheInterface;
use RuntimeException;
use Yiisoft\Cache\ArrayCache;
use Yiisoft\Cache\CacheInterface;

/**
 * Runs the MCP Streamable HTTP transport once authentication has passed.
 *
 * The granted scopes (carried by the access token the authorization step
 * attaches) drive which tools the server exposes.
 *
 * The sessions need the Yii cache of the host on a persistent handler (e.g.
 * RedisCache set as Psr\SimpleCache\CacheInterface): without a cache, or on
 * an ArrayCache that forgets everything between two requests, the
 * configuration is wrong and the request ends in an error.
 *
 * @copyright 2010-2027 Blackcube - Philippe Gaultier
 * @license https://www.blackcube.io/license
 * @link https://www.blackcube.io
 */
class Mcp implements RequestHandlerInterface
{
    /**
     * @param string[] $allowedHosts Host names allowed to reach the endpoint; empty means the host of the current request.
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ScopeGuard $scopeGuard,
        private readonly ContainerInterface $container,
        private readonly array $allowedHosts,
        private readonly ServerInfo $serverInfo,
        private readonly ?CacheInterface $cache = null,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->isCachePersistent() === false) {
            throw new RuntimeException('MCP sessions need a persistent cache: set Psr\\SimpleCache\\CacheInterface to a shared cache such as RedisCache, an ArrayCache loses them between two requests.');
        }

        $scopes = [];
        $accessToken = $request->getAttribute(AccessToken::class);
        if ($accessToken instanceof AccessToken) {
            $scopes = $accessToken->getScopes();
        }

        $allowedHosts = $this->allowedHosts;
        if (empty($allowedHosts) === true) {
            $allowedHosts = [
                $request->getUri()->getHost(),
            ];
        }

        // Same stack as StreamableHttpTransport::defaultMiddleware(), with the allowed hosts;
        // the transport applies ProtocolVersionMiddleware to handshake-era requests itself.
        $middlewares = [
            new CorsMiddleware(),
            new DnsRebindingProtectionMiddleware(allowedHosts: $allowedHosts),
        ];
        $transport = new StreamableHttpTransport(
            request: $request,
            logger: $this->logger,
            middleware: $middlewares,
        );

        /** @var ResponseInterface $httpResponse */
        $httpResponse = McpServerFactory::create($this->cache, $scopes, $this->scopeGuard, $this->container, $this->serverInfo)->run($transport);

        return $httpResponse;
    }

    /**
     * The Yii cache is there and its handler outlives the request: the handler is the
     * Psr\SimpleCache\CacheInterface of the container, which yiisoft/cache defines as an
     * ArrayCache until the host sets its own.
     */
    protected function isCachePersistent(): bool
    {
        $cachePersistent = false;
        if ($this->cache !== null && $this->container->has(PsrCacheInterface::class) === true) {
            $cacheHandler = $this->container->get(PsrCacheInterface::class);
            $cachePersistent = ($cacheHandler instanceof ArrayCache) === false;
        }

        return $cachePersistent;
    }
}
