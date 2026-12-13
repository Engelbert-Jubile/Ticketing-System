<?php

namespace App\Http\Middleware;

use App\Services\PortalAudit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class RecordPortalActivity
{
    public function __construct(private PortalAudit $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        PortalAudit::identify($request);
        $request->attributes->set('portal_audit_actor', $request->user());
        $request->attributes->set('portal_audit_impersonator', $request->session()->get('impersonator_id'));
        $request->attributes->set('portal_audit_previous_errors', $request->session()->get('errors') instanceof ViewErrorBag ? $request->session()->get('errors') : null);

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $this->audit->request($request, $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500,
                (int) ((hrtime(true) - $started) / 1_000_000), ['exception' => get_class($exception)]);
            throw $exception;
        }

        $exception = $response->exception ?? null;
        $status = $response->getStatusCode();
        $outcome = $exception instanceof \Illuminate\Validation\ValidationException ? 422 : $status;
        $this->audit->request($request, $outcome, (int) ((hrtime(true) - $started) / 1_000_000), array_filter([
            'exception' => $exception ? get_class($exception) : null,
            'response_status' => $outcome !== $status ? $status : null,
        ]));
        $response->headers->set('X-Request-ID', $request->attributes->get('portal_audit_id'));

        return $response;
    }
}
