<?php

namespace App\Shared\Observability;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP middleware: accepts a valid UUID in X-Correlation-Id, otherwise starts a
 * new correlation ID, adds it to the log context and echoes it on the response.
 * An invalid header value is ignored, never logged or reflected.
 */
final readonly class AssignCorrelationId
{
    public const HEADER = 'X-Correlation-Id';

    public function __construct(private LogContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = CorrelationId::tryFromString($request->headers->get(self::HEADER)) ?? CorrelationId::generate();

        $this->context->useCorrelationId($correlationId);

        $response = $next($request);
        $response->headers->set(self::HEADER, $correlationId->value);

        return $response;
    }

    /**
     * Clear the context once the response is sent so it cannot leak into the
     * next unit of work of a long-lived process.
     */
    public function terminate(Request $request, Response $response): void
    {
        $this->context->reset();
    }
}
