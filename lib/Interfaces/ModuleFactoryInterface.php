<?php

namespace Therion86\Framework\Interfaces;

/**
 * @codeCoverageIgnore
 */
interface ModuleFactoryInterface
{

    public function registerRoutes(HttpRouterInterface $router): void;

}