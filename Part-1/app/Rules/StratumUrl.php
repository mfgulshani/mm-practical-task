<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only stratum+tcp:// or stratum+ssl:// URLs of the form
 *   stratum+(tcp|ssl)://<hostname or IP>:<port>
 *
 * Anything else (http://, javascript:, embedded credentials, query strings,
 * whitespace, control characters, missing port) is rejected.
 */
class StratumUrl implements ValidationRule
{
    public const SCHEMES = ['stratum+tcp', 'stratum+ssl'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! $this->passes($value)) {
            $fail('The :attribute must be a valid stratum+tcp:// or stratum+ssl:// URL with a host and port, e.g. stratum+tcp://pool.example.com:3333.');
        }
    }

    public function passes(string $value): bool
    {
        if (strlen($value) > 255 || preg_match('/[\s\x00-\x1F\x7F]/', $value)) {
            return false;
        }

        // Cheap structural check first; the scheme is matched case-sensitively and exactly.
        if (! preg_match('#^stratum\+(tcp|ssl)://[^/?\#@]+:\d{1,5}/?$#', $value)) {
            return false;
        }

        $parts = parse_url($value);

        if ($parts === false
            || ! in_array($parts['scheme'] ?? null, self::SCHEMES, true)
            || ! isset($parts['host'], $parts['port'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }

        if ($parts['port'] < 1 || $parts['port'] > 65535) {
            return false;
        }

        $host = trim($parts['host'], '[]'); // allow [IPv6]

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            || (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false && str_contains($host, '.'));
    }
}
