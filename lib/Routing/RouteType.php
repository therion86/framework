<?php

declare(strict_types=1);

namespace Therion86\Framework\Routing;

enum RouteType
{
    case GET;
    case POST;
    case PUT;
    case DELETE;
    case PATCH;

    case CLI;
}
