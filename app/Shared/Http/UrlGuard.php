<?php

namespace App\Shared\Http;

/**
 * Rejects destinations an outbound request must never reach (docs/09, section 2):
 * non-HTTP(S) schemes, credentials in the URL, unusual ports and any host that
 * resolves to a private, loopback, link-local, reserved or metadata address.
 *
 * It is source-agnostic and must run on the initial URL and on every redirect
 * hop. Resolution happens at inspection time, so a host that rebinds between
 * inspection and connection is a known residual risk of this guard.
 */
final readonly class UrlGuard
{
    private const ALLOWED_PORTS = [80, 443];

    public function __construct(private HostResolver $resolver) {}

    /**
     * @throws UnsafeUrlException
     */
    public function inspect(string $url): SafeUrl
    {
        if (preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            throw new UnsafeUrlException(UnsafeUrlReason::Malformed, 'The URL contains control characters or whitespace.');
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'])) {
            throw new UnsafeUrlException(UnsafeUrlReason::Malformed, 'The URL could not be parsed.');
        }

        $scheme = strtolower($parts['scheme']);

        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new UnsafeUrlException(UnsafeUrlReason::NonHttpScheme, 'Only http and https URLs are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException(UnsafeUrlReason::CredentialsInUrl, 'URLs with credentials are not allowed.');
        }

        if (! isset($parts['host']) || $parts['host'] === '') {
            throw new UnsafeUrlException(UnsafeUrlReason::Malformed, 'The URL has no host.');
        }

        $port = $parts['port'] ?? null;

        if ($port !== null && ! in_array($port, self::ALLOWED_PORTS, true)) {
            throw new UnsafeUrlException(UnsafeUrlReason::PortNotAllowed, 'Only ports 80 and 443 are allowed.');
        }

        $host = rtrim(strtolower(trim($parts['host'], '[]')), '.');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver->resolve($host);

        if ($addresses === []) {
            throw new UnsafeUrlException(UnsafeUrlReason::UnresolvableHost, 'The host did not resolve to any address.');
        }

        foreach ($addresses as $address) {
            if (! $this->isPublicAddress($address)) {
                throw new UnsafeUrlException(UnsafeUrlReason::PrivateAddress, 'The host resolves to a non-public address.');
            }
        }

        return new SafeUrl(
            url: $url,
            scheme: $scheme,
            host: $host,
            port: $port,
            path: $parts['path'] ?? '/',
            query: $parts['query'] ?? null,
            resolvedAddresses: $addresses,
        );
    }

    private function isPublicAddress(string $address): bool
    {
        $packed = inet_pton($address);

        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            return $this->isPublicIpv4($address);
        }

        $embedded = $this->embeddedIpv4Of($packed);

        if ($embedded === false) {
            return false;
        }

        if ($embedded !== null) {
            return $this->isPublicIpv4($embedded);
        }

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * The IPv4 address an IPv6 address carries, when it belongs to a range that
     * wraps or translates IPv4: IPv4-mapped (::ffff:0:0/96), IPv4-compatible
     * (::/96), NAT64 (64:ff9b::/96) and 6to4 (2002::/16). Such an address is as
     * public as the IPv4 address inside it. Ranges that cannot be judged from
     * the address alone (local-use NAT64 64:ff9b:1::/48 and Teredo 2001::/32)
     * are refused outright, which is signalled by false. Null means a plain
     * IPv6 address.
     *
     * @param  string  $packed  The 16 bytes of the address.
     * @return string|false|null Dotted IPv4, false to refuse, null when it is not a transition address.
     */
    private function embeddedIpv4Of(string $packed): string|false|null
    {
        $prefix = bin2hex(substr($packed, 0, 12));
        $tail = (string) inet_ntop(substr($packed, 12, 4));

        return match (true) {
            $prefix === str_repeat('0', 20).'ffff',
            $prefix === str_repeat('0', 24),
            $prefix === '0064ff9b'.str_repeat('0', 16) => $tail,
            str_starts_with($prefix, '2002') => (string) inet_ntop(substr($packed, 2, 4)),
            str_starts_with($prefix, '0064ff9b0001'),
            str_starts_with($prefix, '20010000') => false,
            default => null,
        };
    }

    private function isPublicIpv4(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        return ! $this->isSharedAddressSpace($address);
    }

    /**
     * Carrier-grade NAT space (100.64.0.0/10), which PHP's flags do not cover.
     */
    private function isSharedAddressSpace(string $address): bool
    {
        $long = ip2long($address);

        if ($long === false) {
            return false;
        }

        return ($long & 0xFFC00000) === ip2long('100.64.0.0');
    }
}
