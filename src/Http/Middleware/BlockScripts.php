<?php

namespace BlazingSun\Gdpr\Http\Middleware;

use BlazingSun\Gdpr\Blocking\HtmlBlocker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Rewrites the final HTML of text/html responses so nothing optional loads before consent (spec §3.7). */
class BlockScripts
{
    public function __construct(private readonly HtmlBlocker $blocker) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! config('gdpr.enabled') || $response instanceof StreamedResponse || $response instanceof BinaryFileResponse
            || ! str_contains(strtolower((string) $response->headers->get('Content-Type', 'text/html')), 'text/html')) {
            return $response;
        }
        $html = $response->getContent();
        if (! is_string($html) || $html === '') {
            return $response;
        }
        // Illuminate's setContent() replaces `original` (the View); keep it for hosts and their tests.
        $original = $response instanceof IlluminateResponse ? $response->original : null;
        try {
            $response->setContent($this->blocker->transform($html, $request->getHost()));
        } catch (Throwable $e) {
            // Fail closed: a page without blocking would load trackers before consent. Route, not URL: no personal data in logs.
            $failOpen = (bool) config('gdpr.blocking.fail_open', false);
            Log::error($failOpen ? 'GDPR blocking failed; page served without blocking.' : 'GDPR blocking failed; external scripts and iframes held back.', [
                'route' => $request->route()?->getName() ?? $request->route()?->uri(), 'error' => $e::class.': '.$e->getMessage(),
            ]);
            if (! $failOpen) {
                $response->setContent($this->blocker->neutralise($html, $request->getHost()));
            }
        }
        if ($response instanceof IlluminateResponse) {
            $response->original = $original;
        }

        return $response;
    }
}
