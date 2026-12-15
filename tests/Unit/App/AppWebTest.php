<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SmartCampus\App\Csrf;
use SmartCampus\App\Db;
use SmartCampus\App\Http;
use SmartCampus\App\Session;
use SmartCampus\App\View;

final class AppWebTest extends TestCase
{
    public function testCsrfTokenIsStableAndChecked(): void
    {
        $session = [];
        $token = Csrf::token($session);

        $this->assertSame(64, strlen($token));
        $this->assertSame($token, Csrf::token($session));
        $this->assertTrue(Csrf::isValid($session, [Csrf::FIELD => $token]));
        $this->assertFalse(Csrf::isValid($session, [Csrf::FIELD => 'wrong']));
        $this->assertFalse(Csrf::isValid($session, []));
        $this->assertFalse(Csrf::isValid($session, [Csrf::FIELD => ['array']]));
        $this->assertFalse(Csrf::isValid([], [Csrf::FIELD => '']));
    }

    public function testTimezoneDefaultsToTheSchools(): void
    {
        $this->assertSame('Asia/Manila', Db::timezone(''));
        $this->assertSame('Asia/Manila', Db::timezone("UTC'; DROP"));
        $this->assertSame('UTC', Db::timezone('UTC'));
        $this->assertSame('Asia/Manila', date_default_timezone_get(), 'set by app/bootstrap.php');
    }

    public function testEscapesHtml(): void
    {
        $this->assertSame('&lt;b&gt;&quot;A&amp;B&#039;&lt;/b&gt;', View::e('<b>"A&B\'</b>'));
    }

    public function testRefusesUnsafeTemplateNames(): void
    {
        $this->expectException(RuntimeException::class);
        View::render('../index');
    }

    public function testLoginPageEscapesTheUsername(): void
    {
        $html = View::render('login', ['error' => '', 'username' => '"><script>x</script>', 'csrf' => 'tok']);

        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringContainsString('&quot;&gt;&lt;script&gt;', $html);
        $this->assertStringContainsString('name="csrf" value="tok"', $html);
    }

    public function testHomeSaysWhenTheEnrollmentSummaryCannotLoad(): void
    {
        $base = ['user' => ['first_name' => 'Ana'], 'menu' => [], 'overview' => null, 'enrolled' => null, 'csrf' => 'x'];

        $this->assertStringContainsString(
            "The enrollment summary couldn't load.",
            View::render('home', $base + ['summaryFailed' => true])
        );
        $this->assertStringNotContainsString('couldn', View::render('home', $base));
    }

    public function testStudentHomeSaysWhenEnrollmentCannotLoad(): void
    {
        $html = View::render('home', ['user' => ['first_name' => 'Kai'], 'menu' => [], 'overview' => null, 'enrolled' => null,
            'slip' => null, 'summaryFailed' => true, 'csrf' => 'x']);

        $this->assertStringContainsString("couldn't load", $html);
        $this->assertStringNotContainsString('You\'re enrolled', $html);
    }

    public function testIdleUserIsSignedOutWithANote(): void
    {
        $now = 1_000_000;
        $active = ['user' => ['id' => 1], 'last_seen' => $now - Session::IDLE_SECONDS, 'csrf' => 't'];
        $this->assertFalse(Session::expireIdle($active, $now), 'exactly at the limit: still signed in');
        $this->assertSame(['id' => 1], $active['user']);
        $this->assertSame($now, $active['last_seen']);

        $idle = ['user' => ['id' => 1], 'last_seen' => $now - Session::IDLE_SECONDS - 1, 'csrf' => 't'];
        $this->assertTrue(Session::expireIdle($idle, $now));
        $this->assertSame(['signed_out_idle' => true, 'last_seen' => $now], $idle, 'user and token gone');

        $visitor = ['last_seen' => $now - 99999];
        $this->assertFalse(Session::expireIdle($visitor, $now), 'nobody signed in: nothing to sign out');
    }

    public function testLoginPageShowsWhyTheUserWasSignedOut(): void
    {
        $html = View::render('login', ['error' => '', 'notice' => 'You were signed out after 2 hours without activity. Please sign in again.', 'username' => '', 'csrf' => 'x']);
        $this->assertStringContainsString('class="notice" role="status">You were signed out after 2 hours', $html);

        $html = View::render('login', ['error' => 'Wrong.', 'notice' => 'You were signed out.', 'username' => '', 'csrf' => 'x']);
        $this->assertStringNotContainsString('signed out', $html, 'an error takes its place');
    }

    public function testClientIpPrefersTheHeaderCloudflareSets(): void
    {
        $this->assertSame('198.51.100.7', Http::clientIp(['HTTP_CF_CONNECTING_IP' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5, 198.51.100.7', 'REMOTE_ADDR' => '10.0.0.1']));
        $this->assertSame('198.51.100.8', Http::clientIp(['HTTP_TRUE_CLIENT_IP' => '198.51.100.8', 'REMOTE_ADDR' => '10.0.0.1']));
        $this->assertSame('198.51.100.8', Http::clientIp(['HTTP_CF_CONNECTING_IP' => 'junk', 'HTTP_TRUE_CLIENT_IP' => '198.51.100.8']));
    }

    public function testAFakedForwardedAddressIsIgnored(): void
    {
        // The visitor sent the first entry; the proxy added the last one.
        $this->assertSame('198.51.100.9', Http::clientIp(['HTTP_X_FORWARDED_FOR' => '203.0.113.5, 198.51.100.9', 'REMOTE_ADDR' => '10.0.0.1']));
        $this->assertSame('10.0.0.1', Http::clientIp(['HTTP_X_FORWARDED_FOR' => '203.0.113.5, junk', 'REMOTE_ADDR' => '10.0.0.1']));
        $this->assertSame('10.0.0.1', Http::clientIp(['REMOTE_ADDR' => '10.0.0.1']));
    }

    public function testHttpsDetectedBehindRenderProxy(): void
    {
        $this->assertTrue(Session::isHttps(['HTTP_X_FORWARDED_PROTO' => 'https']));
        $this->assertTrue(Session::isHttps(['HTTPS' => 'on']));
        $this->assertFalse(Session::isHttps(['HTTPS' => 'off']));
        $this->assertFalse(Session::isHttps([]));
    }
}
