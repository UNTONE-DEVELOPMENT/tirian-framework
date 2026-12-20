<?php

namespace Tirian\API;

use Attribute;

#[Attribute]
class API
{
    // route takes the same keys as a route block: ['adminOnly', 'rateLimit' => [30, 60]]
    public function __construct(public string $method = 'POST', public string $path = '', public array $route = []) {}
}
