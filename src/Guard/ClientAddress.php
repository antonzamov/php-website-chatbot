<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Guard;

final class ClientAddress
{
    /**
     * @param array<string, mixed> $server         usually $_SERVER
     * @param list<string>         $trustedProxies addresses or ranges such as "10.0.0.0/8"
     */
    public static function of(array $server, array $trustedProxies = []): string
    {
        $address = (string) ($server['REMOTE_ADDR'] ?? '');

        // Anybody can send an X-Forwarded-For header. It counts only when our own
        // proxy is on the line, and is read from the right: the last entry is the
        // one that proxy has added.
        $chain = explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''));
        while ($chain !== [] && self::isTrusted($address, $trustedProxies)) {
            $previous = trim(array_pop($chain));
            if (filter_var($previous, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $address = $previous;
        }

        return self::group($address);
    }

    /** @param list<string> $ranges */
    private static function isTrusted(string $address, array $ranges): bool
    {
        foreach ($ranges as $range) {
            if (self::isInRange($address, $range)) {
                return true;
            }
        }

        return false;
    }

    private static function isInRange(string $address, string $range): bool
    {
        [$network, $bits] = [...explode('/', $range), null];
        if ($bits !== null && !ctype_digit($bits)) {
            // "10.0.0.0/" would otherwise mean the whole internet.
            throw new \InvalidArgumentException("Not a range of addresses: $range");
        }

        $address = (string) @inet_pton($address);
        $network = (string) @inet_pton((string) $network);
        if ($address === '' || strlen($address) !== strlen($network)) {
            return false;
        }

        $bits = min((int) ($bits ?? 128), strlen($network) * 8);
        $mask = str_repeat("\xff", intdiv($bits, 8));
        if ($bits % 8 !== 0) {
            $mask .= chr(0xff << (8 - $bits % 8) & 0xff);
        }
        $mask = str_pad($mask, strlen($network), "\0");

        return ($address & $mask) === ($network & $mask);
    }

    /**
     * An IPv6 customer gets at least a /64, which is more addresses than anybody
     * can count. All of them are one visitor.
     */
    private static function group(string $address): string
    {
        $binary = (string) @inet_pton($address);
        if (strlen($binary) !== 16) {
            return $address;
        }

        $ipv4Mapped = str_repeat("\0", 10) . "\xff\xff";
        if (str_starts_with($binary, $ipv4Mapped)) {
            return (string) inet_ntop(substr($binary, 12));
        }

        return inet_ntop(substr($binary, 0, 8) . str_repeat("\0", 8)) . '/64';
    }
}
