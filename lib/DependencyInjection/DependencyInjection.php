<?php

declare(strict_types=1);

namespace Therion86\Framework\DependencyInjection;

abstract class DependencyInjection
{

    private DependencyInjectionContainer $container;

    public function __construct()
    {
        $this->container = new DependencyInjectionContainer($this);
    }


    public function getContainer(): DependencyInjectionContainer
    {
        return $this->container;
    }
}