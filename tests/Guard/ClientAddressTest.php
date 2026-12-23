<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Guard;

use AntonZamov\Chatbot\Guard\ClientAddress;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ClientAddressTest extends TestCase
{
    public function testIgnoresForwardedHeadersFromStrangers(): void
    {
        self::assertSame('198.51.100.7', $this->address('198.51.100.7', '10.9.9.9'));
        self::assertSame('198.51.100.7', $this->address('198.51.100.7', '10.9.9.9', ['10.0.0.0/8']));
    }

    public function testReadsTheChainOfProxiesFromTheRight(): void
    {
        // The visitor sent "1.1.1.1", the proxies added the rest.
        self::assertSame(
            '198.51.100.7',
            $this->address('10.0.0.1', '1.1.1.1, 198.51.100.7, 10.0.0.2', ['10.0.0.0/8']),
        );
    }

    public function testStopsAtNonsenseInTheHeader(): void
    {
        self::assertSame('10.0.0.1', $this->address('10.0.0.1', '1.1.1.1, <script>', ['10.0.0.1']));
        self::assertSame('10.0.0.1', $this->address('10.0.0.1', '', ['10.0.0.1']));
    }

    public function testUnderstandsRanges(): void
    {
        self::assertSame('1.1.1.1', $this->address('172.31.255.255', '1.1.1.1', ['172.16.0.0/12']));
        self::assertSame('172.32.0.0', $this->address('172.32.0.0', '1.1.1.1', ['172.16.0.0/12']));
        self::assertSame('1.1.1.1', $this->address('2001:db8::5', '1.1.1.1', ['2001:db8::/32']));
        self::assertSame('10.0.0.1', $this->address('10.0.0.1', '1.1.1.1', ['2001:db8::/32', 'nonsense', '']));
    }

    #[TestWith(['10.0.0.0/'])]
    #[TestWith(['10.0.0.0/x'])]
    public function testATypoInTheRangesDoesNotTrustEverybody(string $range): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->address('198.51.100.7', '1.1.1.1', [$range]);
    }

    public function testTakesAnIpv6NetworkForOneVisitor(): void
    {
        self::assertSame('2001:db8:1:2::/64', $this->address('2001:db8:1:2:aaaa::1'));
        self::assertSame('2001:db8:1:2::/64', $this->address('2001:db8:1:2:bbbb::9'));
        self::assertSame('2001:db8:1:3::/64', $this->address('2001:db8:1:3::1'));
    }

    public function testKeepsMappedIpv4AddressesApart(): void
    {
        self::assertSame('192.0.2.1', $this->address('::ffff:192.0.2.1'));
        self::assertSame('192.0.2.2', $this->address('::ffff:192.0.2.2'));
    }

    /** @param list<string> $proxies */
    private function address(string $remote, ?string $forwarded = null, array $proxies = []): string
    {
        $server = ['REMOTE_ADDR' => $remote] + ($forwarded === null ? [] : ['HTTP_X_FORWARDED_FOR' => $forwarded]);

        return ClientAddress::of($server, $proxies);
    }
}
