<?php

namespace App\Webhooks;

/**
 * HMAC-SHA256 of "{timestamp}.{raw body}".
 *
 * The timestamp is part of the signature, so nobody can send an old request with a new date.
 */
final readonly class Signature
{
    public const string HEADER = 'X-Webhook-Signature';

    public const string TIMESTAMP_HEADER = 'X-Webhook-Timestamp';

    public function __construct(
        #[\SensitiveParameter] private string $secret,
        private int $tolerance,
    ) {}

    public function sign(string $body, int $timestamp): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$body}", $this->secret);
    }

    public function isValid(string $body, string $timestamp, string $signature, int $now): bool
    {
        // With an empty secret, anyone could create a valid signature.
        if ($this->secret === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        return abs($now - (int) $timestamp) <= $this->tolerance
            && hash_equals($this->sign($body, (int) $timestamp), $signature);
    }
}
