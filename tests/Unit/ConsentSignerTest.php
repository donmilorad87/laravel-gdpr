<?php

namespace BlazingSun\Gdpr\Tests\Unit;

use BlazingSun\Gdpr\Consent\ConsentSigner;
use BlazingSun\Gdpr\Support\Ip;
use BlazingSun\Gdpr\Tests\TestCase;
use RuntimeException;

class ConsentSignerTest extends TestCase
{
    private const UUID = '0b6f3b0e-7b51-4d8f-9a63-3c3b1f6b9c11';

    public function test_signature_is_32_hex_chars_over_sorted_services_and_issue_time(): void
    {
        $signer = app(ConsentSigner::class);
        $a = $signer->sign(self::UUID, 3, ['theme', 'consent', 'session'], 1700000000);
        $b = $signer->sign(self::UUID, 3, ['session', 'theme', 'consent'], 1700000000);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $a);
        $this->assertSame($a, $b);
        $this->assertNotSame($a, $signer->sign(self::UUID, 4, ['theme', 'consent', 'session'], 1700000000));
        $this->assertNotSame($a, $signer->sign(self::UUID, 3, ['theme', 'consent', 'session'], 1700000001));
        $expected = substr(hash_hmac('sha256', self::UUID.'|3|1700000000|consent.session.theme', $signer->secret()), 0, 32);
        $this->assertSame($expected, $a);
    }

    public function test_secret_is_derived_from_app_key_and_is_not_the_key(): void
    {
        $secret = app(ConsentSigner::class)->secret();
        $this->assertSame(64, strlen($secret));
        $this->assertStringNotContainsString(str_repeat('k', 32), $secret);
    }

    public function test_an_empty_app_key_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_KEY');
        (new ConsentSigner(''))->sign(self::UUID, 1, [], time());
    }

    public function test_cookie_round_trip(): void
    {
        $signer = app(ConsentSigner::class);
        $now = time();
        $value = $signer->cookieValue(self::UUID, 2, ['consent', 'theme'], $now);
        $this->assertSame('v2~'.self::UUID.'~'.$now.'~consent.theme~'.$signer->sign(self::UUID, 2, ['consent', 'theme'], $now), $value);

        $parsed = $signer->verify($value, 2, 180);
        $this->assertSame(['consent', 'theme'], $parsed['services']);
        $this->assertSame(self::UUID, $parsed['consent_id']);
        $this->assertSame($now, $parsed['issued_at']);
    }

    public function test_cookie_is_rejected_when_tampered_malformed_or_outdated(): void
    {
        $signer = app(ConsentSigner::class);
        $now = time();
        $value = $signer->cookieValue(self::UUID, 2, ['consent'], $now);

        $this->assertNull($signer->verify(str_replace('~consent~', '~consent.marketing_px~', $value), 2, 180));
        $this->assertNull($signer->verify(str_replace('~'.$now.'~', '~'.($now + 1).'~', $value), 2, 180), 'issue time is signed');
        $this->assertNull($signer->verify($value, 3, 180));
        $this->assertNull($signer->verify('garbage', 2, 180));
        $this->assertNull($signer->verify('', 2, 180));
        $this->assertNull($signer->verify('v2~not-a-uuid~1~consent~'.str_repeat('a', 32), 2, 180));
    }

    public function test_cookie_older_than_cookie_days_is_rejected(): void
    {
        $signer = app(ConsentSigner::class);
        $old = $signer->cookieValue(self::UUID, 2, ['consent'], time() - 31 * 86400);
        $this->assertNull($signer->verify($old, 2, 30));
        $this->assertNotNull($signer->verify($old, 2, 32));
        $this->assertNull($signer->verify($signer->cookieValue(self::UUID, 2, ['consent'], time() + 3600), 2, 30), 'issued in the future');
    }

    public function test_ip_is_anonymised(): void
    {
        $this->assertSame('203.0.113.0', Ip::anonymise('203.0.113.77'));
        $this->assertSame('2001:db8:abcd::', Ip::anonymise('2001:db8:abcd:12:34:56:78:9'));
        $this->assertNull(Ip::anonymise('nonsense'));
        $this->assertNull(Ip::anonymise(null));
    }

    public function test_rate_limit_key_groups_ipv6_by_64_prefix(): void
    {
        $this->assertSame('2001:db8:1:2::/64', Ip::limiterKey('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertSame(Ip::limiterKey('2001:db8:1:2::1'), Ip::limiterKey('2001:db8:1:2:ffff::9'));
        $this->assertNotSame(Ip::limiterKey('2001:db8:1:2::1'), Ip::limiterKey('2001:db8:1:3::1'));
        $this->assertSame('203.0.113.77', Ip::limiterKey('203.0.113.77'));
        $this->assertSame('::ffff:203.0.113.77', Ip::limiterKey('::ffff:203.0.113.77'));
    }
}
