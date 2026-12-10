<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * Header X‑Forwarded yang boleh dianggap.
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_AWS_ELB;

    protected function setTrustedProxyIpAddresses(Request $request): void
    {
        $trusted = [];
        foreach (explode(',', (string) config('security.trusted_proxies', '')) as $entry) {
            $entry = trim($entry);
            [$ip, $prefix] = array_pad(explode('/', $entry, 2), 2, null);
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                continue;
            }

            $maxPrefix = str_contains($ip, ':') ? 128 : 32;
            if ($prefix !== null && (! ctype_digit($prefix) || (int) $prefix < 1 || (int) $prefix > $maxPrefix)) {
                continue;
            }

            $trusted[] = $entry;
        }

        $this->setTrustedProxyIpAddressesToSpecificIps($request, $trusted);
    }
}
