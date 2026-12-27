<?php

namespace App\Http\Middleware;

use App\Webhooks\Signature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class VerifyStoreSignature
{
    public function __construct(private Signature $signature) {}

    public function handle(Request $request, Closure $next): Response
    {
        $valid = $this->signature->isValid(
            $request->getContent(),
            (string) $request->header(Signature::TIMESTAMP_HEADER),
            (string) $request->header(Signature::HEADER),
            now()->getTimestamp(),
        );

        // One message for every reason, so the answer does not help someone who tries to guess.
        abort_unless($valid, 401, 'Invalid signature.');

        return $next($request);
    }
}
