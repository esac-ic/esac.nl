<?php

namespace App\CustomClasses\Eboekhouden;

use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Eboekhouden
{
    private string $_baseUrl;

    public function __construct()
    {
        $this->_baseUrl = Config::get('eboekhouden.url') ?? '';
    }

    protected function startSession(): ApiToken
    {
        // Request an access token
        $response = $this->withLimits(Http::acceptJson())->post($this->_baseUrl . '/v1/session', [
            'accessToken' => Config::get('eboekhouden.api_token'),
            'source' => Config::get('eboekhouden.source'),
        ]);

        $response->throw();

        // Store the token in the database
        if ($response->ok()) {
            $response = $response->json();
            // Subtract a couple of seconds of the expiry time to compensate for the RTT between us and eboekhouden
            return new ApiToken($response['token'], $response['expiresIn'] - 5);
        }
        throw new Exception("Failed to retrieve an eboekhouden access token");
    }

    /**
     * The session for the configured URL and API token: a new EBOEKHOUDEN_API_TOKEN starts a new session right away,
     * instead of the old one being used until it expires.
     */
    protected function getSession(bool $fresh = false): string
    {
        $key = 'eboekhouden-session:' . sha1(
            $this->_baseUrl . '|' . Config::get('eboekhouden.api_token') . '|' . Config::get('eboekhouden.source')
        );
        $token = $fresh ? null : Cache::get($key);
        if (!$token instanceof ApiToken || $token->isExpired()) {
            $token = $this->startSession();
            Cache::put($key, $token, max(1, $token->secondsLeft()));
        }
        return $token->token;
    }

    protected function http(bool $freshSession = false): PendingRequest
    {
        $sessionToken = $this->getSession($freshSession);
        return $this->withLimits(Http::baseUrl($this->_baseUrl)
            ->withHeader("Authorization", $sessionToken)
            ->acceptJson());
    }

    private function withLimits(PendingRequest $request): PendingRequest
    {
        return $request
            ->timeout(10)
            ->retry(3, fn (int $attempt) => $attempt * 500, fn ($exception) => $exception instanceof RequestException
                && in_array($exception->response->status(), [429, 503], true), throw: false);
    }


    /**
     * Sends a request. When e-Boekhouden no longer accepts the session (it ended early, or the API token behind it was
     * replaced), it is sent once more with a new session.
     *
     * @param callable(PendingRequest): Response $request
     * @throws RequestException
     */
    private function send(callable $request): Collection
    {
        $response = $request($this->http());
        if (self::sessionRejected($response)) {
            $response = $request($this->http(freshSession: true));
        }
        return $response->throw()->collect();
    }

    private static function sessionRejected(Response $response): bool
    {
        return $response->status() === 401 || str_starts_with((string) $response->json('code'), 'API_SESSION_');
    }

    /**
     * @throws RequestException
     */
    public function get(string $url): Collection
    {
        return $this->send(fn (PendingRequest $http) => $http->get($url));
    }

    /**
     * @throws RequestException
     */
    public function post(string $url, array $body): Collection
    {
        return $this->send(fn (PendingRequest $http) => $body ? $http->asJson()->post($url, $body) : $http->post($url));
    }

    /**
     * @throws RequestException
     */
    public function patch(string $url, array $body): Collection
    {
        return $this->send(fn (PendingRequest $http) => $body ? $http->asJson()->patch($url, $body) : $http->patch($url));
    }

    /**
     * @throws RequestException
     */
    public function delete(string $url, array $body = []): Collection
    {
        return $this->send(fn (PendingRequest $http) => $body ? $http->asJson()->delete($url, $body) : $http->delete($url, $body));
    }
}
