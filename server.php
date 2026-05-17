#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use Mcp\Server;
use Mcp\Server\Transport\StdioTransport;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;

// PSR-16 cache for attribute discovery (speeds up cold starts after first run)
$cache = new Psr16Cache(
    new FilesystemAdapter('laravel-demo-mcp', 3600, __DIR__ . '/cache')
);

// Build the MCP server using attribute-based discovery
$server = Server::builder()
    ->setServerInfo('laravel-demo-mcp', '1.0.0')
    ->setDiscovery(
        basePath: __DIR__,
        scanDirs: ['src'],
        excludeDirs: ['vendor', 'tests', 'cache'],
        cache: $cache,
    )
    ->build();

// Start with stdio transport (for Claude Desktop / local use)
$server->run(new StdioTransport());
