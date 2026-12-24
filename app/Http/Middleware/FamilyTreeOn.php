<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While the family tree is switched off, its addresses do not exist. */
class FamilyTreeOn
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('features.family_tree'), 404);

        return $next($request);
    }
}
