<?php

declare(strict_types=1);

namespace Therion86\Framework\Interfaces;

use Therion86\Framework\Routing\Route;

/**
 * Middlewares run after the route was matched and before the handler is built.
 * Dependencies are injected via constructor, like in a handler.
 *
 * Return the response with status code 200 to continue with the next middleware (and finally the handler).
 * Any other status code stops the request and the returned response is sent as it is.
 *
 * @codeCoverageIgnore
 */
interface MiddlewareInterface
{
    public function execute(HttpRequestInterface $request, ResponseInterface $response, Route $route): ResponseInterface;
}
