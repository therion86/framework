<?php

declare(strict_types=1);

namespace Therion86\Framework\Interfaces;

/**
 * @codeCoverageIgnore
 */
interface ModuleFactoryInterface
{

    public function registerRoutes(HttpRouterInterface $router): void;

}