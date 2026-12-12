<?php

namespace Tests\Unit\Eboekhouden;

use App\CustomClasses\Eboekhouden\Eboekhouden;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use TestCase;
use function PHPUnit\Framework\assertEquals;

class SessionTokenTest extends TestCase {
    use RefreshDatabase;
    private $_baseurl = 'https://api.e-boekhouden.nl';

    protected function setUp(): void
    {
        parent::setup();

        $this->_baseurl = Config::get('eboekhouden.url') ?? '';
    }

    public function test_basic()
    {
        Http::preventStrayRequests();
        Http::fake([
            ($this->_baseurl . '/v1/session') => ['token' => "specialToken", 'expiresIn' => 10000],
            ($this->_baseurl . '/test-request') => [ 'some-header' => "ok" ],
        ]);

        $eboekhouden = $this->app->make(Eboekhouden::class);
        $response = $eboekhouden->get('test-request');

        assertEquals("ok", $response["some-header"]);

        // Session request
        Http::assertSent(function (Request $request) {
            return $request->url() == $this->_baseurl . '/v1/session' &&
                $request['accessToken'] == Config::get('eboekhouden.api_token') &&
                $request['source'] == Config::get('eboekhouden.source');
        });
        // Test request
        Http::assertSent(function (Request $request) {
            return $request->hasHeader('Authorization', 'specialToken') &&
                $request->url() == $this->_baseurl . '/test-request';
        });

        Http::assertSentCount(2);
    }

    public function test_token_storage()
    {
        Http::preventStrayRequests();
        Http::fake([
            ($this->_baseurl . '/v1/session') => ['token' => "specialToken", 'expiresIn' => 10000],
            ($this->_baseurl . '/test-request') => [ 'some-header' => "ok" ],
        ]);

        $eboekhouden = $this->app->make(Eboekhouden::class);

        // Send first request (should retrieve a session token)
        $response = $eboekhouden->get('test-request');
        assertEquals("ok", $response["some-header"]);
        // Send second request (shouldn't retrieve a session token)
        $response = $eboekhouden->get('test-request');
        assertEquals("ok", $response["some-header"]);

        // Session request
        Http::assertSent(function (Request $request) {
            return $request->url() == $this->_baseurl . '/v1/session' &&
                $request['accessToken'] == Config::get('eboekhouden.api_token') &&
                $request['source'] == Config::get('eboekhouden.source');
        });
        // Test request
        Http::assertSent(function (Request $request) {
            return $request->hasHeader('Authorization', 'specialToken') &&
                $request->url() == $this->_baseurl . '/test-request';
        });

        Http::assertSentCount(3);
    }

    public function test_token_expiration()
    {
        Http::preventStrayRequests();
        Http::fake([
            ($this->_baseurl . '/v1/session') => ['token' => "specialToken", 'expiresIn' => 0],
            ($this->_baseurl . '/test-request') => [ 'some-header' => "ok" ],
        ]);

        $eboekhouden = $this->app->make(Eboekhouden::class);

        // Send first request (should retrieve a session token)
        $response = $eboekhouden->get('test-request');
        assertEquals("ok", $response["some-header"]);
        // Send second request (should also retrieve a session token)
        $response = $eboekhouden->get('test-request');
        assertEquals("ok", $response["some-header"]);

        // Session request
        Http::assertSent(function (Request $request) {
            return $request->url() == $this->_baseurl . '/v1/session' &&
                $request['accessToken'] == Config::get('eboekhouden.api_token') &&
                $request['source'] == Config::get('eboekhouden.source');
        });
        // Test request
        Http::assertSent(function (Request $request) {
            return $request->hasHeader('Authorization', 'specialToken') &&
                $request->url() == $this->_baseurl . '/test-request';
        });

        Http::assertSentCount(4);
    }

    public function test_a_session_e_boekhouden_no_longer_accepts_is_replaced_once()
    {
        // e.g. the session ended early on e-Boekhouden's side: the cached one is rejected, a new one works
        $sessions = 0;
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$sessions) {
            if ($request->url() === $this->_baseurl . '/v1/session') {
                return Http::response(['token' => 'session-' . ++$sessions, 'expiresIn' => 3600]);
            }
            return $request->hasHeader('Authorization', 'session-1')
                ? Http::response(['code' => 'API_SESSION_001', 'title' => 'Session is invalid.'], 401)
                : Http::response(['some-header' => 'ok']);
        });
        $eboekhouden = $this->app->make(Eboekhouden::class);

        assertEquals('ok', $eboekhouden->get('test-request')['some-header']);
        assertEquals('ok', $eboekhouden->get('test-request')['some-header']);

        assertEquals(2, $sessions); // the new session is kept for the next request
    }

    public function test_a_request_that_is_rejected_again_fails_instead_of_retrying_forever()
    {
        $sessions = 0;
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$sessions) {
            if ($request->url() === $this->_baseurl . '/v1/session') {
                return Http::response(['token' => 'session-' . ++$sessions, 'expiresIn' => 3600]);
            }
            return Http::response(['message' => 'Unauthorized'], 401);
        });

        try {
            $this->app->make(Eboekhouden::class)->get('test-request');
            $this->fail('a rejected request should fail');
        } catch (RequestException $e) {
            assertEquals(401, $e->response->status());
        }
        assertEquals(2, $sessions);
    }

    public function test_a_new_api_token_starts_a_new_session_right_away()
    {
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $request->url() === $this->_baseurl . '/v1/session'
            ? Http::response(['token' => 'session-for-' . $request['accessToken'], 'expiresIn' => 3600])
            : Http::response(['some-header' => 'ok']));
        $eboekhouden = $this->app->make(Eboekhouden::class);

        Config::set('eboekhouden.api_token', 'old-token');
        $eboekhouden->get('test-request');
        Config::set('eboekhouden.api_token', 'new-token');
        $eboekhouden->get('test-request');

        Http::assertSent(fn (Request $request) => $request->url() === $this->_baseurl . '/test-request'
            && $request->hasHeader('Authorization', 'session-for-new-token'));
        Http::assertSentCount(4);
    }

    public function test_the_session_request_has_a_timeout_and_is_retried_when_busy()
    {
        $sessionAttempts = 0;
        $sessionTimeout = null;
        Http::preventStrayRequests();
        Http::fake(function (Request $request, array $options) use (&$sessionAttempts, &$sessionTimeout) {
            if ($request->url() === $this->_baseurl . '/v1/session') {
                $sessionTimeout = $options['timeout'] ?? null;
                return ++$sessionAttempts === 1
                    ? Http::response(['message' => 'busy'], 503)
                    : Http::response(['token' => 'specialToken', 'expiresIn' => 10000]);
            }
            return Http::response(['some-header' => 'ok']);
        });

        $response = $this->app->make(Eboekhouden::class)->get('test-request');

        assertEquals('ok', $response['some-header']);
        assertEquals(2, $sessionAttempts);
        assertEquals(10, $sessionTimeout);
    }
}
