<?php

namespace App\Http\Middleware;

use App\Services\WorkspaceAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceAccess
{
    public function __construct(private WorkspaceAccess $access) {}

    public function handle(Request $request, Closure $next, ?string $workspace = null): Response
    {
        $this->access->ensure($request->user(), $workspace ?? $request->route('type'));

        return $next($request);
    }
}
