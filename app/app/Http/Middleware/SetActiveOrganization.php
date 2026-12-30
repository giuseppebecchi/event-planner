<?php

namespace App\Http\Middleware;

use App\Support\ActiveOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetActiveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(ActiveOrganization::class);
        if ($user = $request->user()) {
            $context->organization = $context->resolve($request, $user);
            abort_unless($user->canOperateUnderPlan($context->organization), 403, __('The company has reached its Admin user limit.'));
        }

        return $next($request);
    }
}
