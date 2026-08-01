<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * SSRF guard for the Direct URL source - the one place this extension fetches
 * a URL the user, not an admin-configured API, supplies. Rejects anything
 * that isn't a plain http(s) URL resolving only to public IPs: private
 * ranges (RFC1918/fc00::/7), loopback, link-local (this also covers the
 * 169.254.169.254 cloud-metadata endpoint used by most SSRF-to-credential-
 * theft attacks), and other IANA-reserved ranges are all rejected via PHP's
 * own FILTER_VALIDATE_IP range flags rather than hand-rolled CIDR checks.
 *
 * Hostname resolution happens at call time via the OS resolver
 * (gethostbyname()/dns_get_record()), so this class is only fully exercised
 * with network access - the unit test sticks to IP-literal URLs (no DNS
 * needed) to stay a true, network-independent unit test; hostname-based
 * cases are covered by the manual verification pass after deploy instead.
 */
class UrlSafetyChecker
{
    public static function isSafe(string $url): bool
    {
        $parts = parse_url($url);

        if (!$parts || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        $host = trim($parts['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolveHost($host);

        if (empty($ips)) {
            // Couldn't resolve at all - fail closed rather than let an
            // unresolvable/ambiguous host through.
            return false;
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    public static function assertSafe(string $url): void
    {
        if (!self::isSafe($url)) {
            throw new \RuntimeException("This URL is not allowed: only public http/https URLs are permitted (got: {$url}).");
        }
    }

    /**
     * @return string[]
     */
    private static function resolveHost(string $host): array
    {
        $ips = [];

        $ipv4 = @gethostbyname($host);
        if ($ipv4 !== $host && filter_var($ipv4, FILTER_VALIDATE_IP)) {
            $ips[] = $ipv4;
        }

        $aaaaRecords = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaaRecords)) {
            foreach ($aaaaRecords as $record) {
                if (isset($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        return $ips;
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
