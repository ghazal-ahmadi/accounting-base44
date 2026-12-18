<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;

/**
 * Every middleware wraps the next layer of the pipeline.
 */
interface Middleware
{
    public function handle(Request $request, callable $next): Response;
}
