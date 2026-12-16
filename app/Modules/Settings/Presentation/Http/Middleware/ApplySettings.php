<?php

namespace App\Modules\Settings\Presentation\Http\Middleware;

use App\Modules\Settings\Application\ApplyStoredSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApplySettings
{
    public function __construct(private readonly ApplyStoredSettings $apply) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        ($this->apply)();

        return $next($request);
    }
}
