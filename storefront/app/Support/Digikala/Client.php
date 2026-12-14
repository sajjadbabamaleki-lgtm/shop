<?php

namespace App\Support\Digikala;

use App\Models\DigikalaSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Digikala's seller Open API, the part this shop uses.
 *
 * Read off their own specification (`/open-api/v1/doc/specification.yml`,
 * 320 operations, OpenAPI 3.0) and their sandbox's mock answers, on
 * 2026-12-14. The token is the seller's «توکن اختصاصی» and is sent as a bearer
 * token. It is unlocked in the panel with this server's own RSA key and kept
 * encrypted (`Keys`), or set as `DIGIKALA_TOKEN` on the Liara app, which wins
 * when present — and never typed into a chat: Digikala's own panel warns that
 * handing it to anybody is a breach.
 *
 * Every answer comes back as the decoded body. Anything that is not a success
 * throws `Refused` carrying Digikala's own sentences, because «ارسال نشد»
 * without the reason is a message nobody can act on.
 */
class Client
{
    /** Whether there is a token at all — asked on every panel page, so it never calls Digikala. */
    public function configured(): bool
    {
        if ((string) config('services.digikala.token') !== '') {
            return true;
        }

        try {
            return (string) DigikalaSetting::current()->token !== '';
        } catch (\Throwable) {
            return false;
        }
    }

    /** `DIGIKALA_TOKEN` when it is set on Liara, else the one the panel unlocked with this server's key. */
    public function token(): string
    {
        $env = (string) config('services.digikala.token');
        if ($env !== '') {
            return $env;
        }

        try {
            return (string) app(Keys::class)->token();
        } catch (\Throwable) {
            return '';
        }
    }

    /** @return array<string, mixed> */
    public function get(string $path, array $query = []): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get($path, $query));
    }

    /** @return array<string, mixed> */
    public function post(string $path, array $body = []): array
    {
        return $this->send(fn (PendingRequest $http) => $http->post($path, $body));
    }

    /** @return array<string, mixed> */
    public function put(string $path, array $body = []): array
    {
        return $this->send(fn (PendingRequest $http) => $http->put($path, $body));
    }

    public function patch(string $path, array $body = []): array
    {
        return $this->send(fn (PendingRequest $http) => $http->patch($path, $body));
    }

    /** @return array<string, mixed> */
    public function upload(string $path, string $bytes, string $filename): array
    {
        return $this->send(fn (PendingRequest $http) => $http->attach('file', $bytes, $filename)->post($path));
    }

    /**
     * The User-Agents tried, in order. Digikala's gateway answered the first
     * live product call (2026-12-14, `search/category/v2`) with «Invalid
     * User-Agent!» to Laravel's default `GuzzleHttp/7`, while the token call
     * an hour earlier had taken it — so which agents it accepts, and where,
     * is not something their document says. `DIGIKALA_USER_AGENT` goes first
     * when set; the one that worked is remembered for a day.
     *
     * @return list<string>
     */
    public static function agents(): array
    {
        $remembered = (string) Cache::get(self::AGENT_KEY, '');

        return array_values(array_unique(array_filter([
            (string) config('services.digikala.user_agent'),
            $remembered,
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'VikyPlus/1.0 (+https://vikyplus.ir)',
            'PostmanRuntime/7.43.0',
            'GuzzleHttp/7',
        ])));
    }

    public const AGENT_KEY = 'digikala:user-agent';

    /** Whether an answer is the gateway refusing the agent rather than the request. */
    public static function agentRefused(Response $response): bool
    {
        return $response->failed() && stripos($response->body(), 'User-Agent') !== false;
    }

    /**
     * One request, asked again under the next agent while the gateway refuses
     * the agent itself. Shared with `Keys`, whose token calls go to the same
     * gateway.
     *
     * @param  callable(string): PendingRequest  $build
     * @param  callable(PendingRequest): Response  $call
     */
    public static function withAgents(callable $build, callable $call): Response
    {
        $response = null;
        foreach (self::agents() as $agent) {
            try {
                $response = $call($build($agent)->withUserAgent($agent));
            } catch (ConnectionException $e) {
                throw new Refused('به دیجی‌کالا وصل نشد: '.$e->getMessage());
            }

            if (! self::agentRefused($response)) {
                Cache::put(self::AGENT_KEY, $agent, now()->addDay());

                return $response;
            }
        }

        return $response;
    }

    /** @param  callable(PendingRequest): Response  $call */
    private function call(callable $call, string $token): Response
    {
        return self::withAgents(
            fn () => Http::baseUrl(rtrim((string) config('services.digikala.base_url'), '/'))
                ->withToken($token)
                ->acceptJson()
                ->timeout(40)
                ->connectTimeout(10),
            $call,
        );
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @return array<string, mixed>
     */
    private function send(callable $call): array
    {
        if (! $this->configured()) {
            throw new Refused('توکن دیجی‌کالا روی سرور تنظیم نشده است.');
        }

        $response = $this->call($call, $this->token());

        // An access token Digikala no longer accepts: mint the next one once
        // and ask again. Only for a token this panel holds — a Liara one has
        // no refresh token behind it.
        if ($response->status() === 401 && (string) config('services.digikala.token') === '' && app(Keys::class)->canRefresh()) {
            try {
                $response = $this->call($call, app(Keys::class)->refresh(force: true));
            } catch (Refused) {
                // Report the original refusal below.
            }
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];

        if ($response->status() === 429) {
            throw new Refused('دیجی‌کالا گفت درخواست‌ها زیاد است؛ کمی بعد دوباره امتحان کنید.');
        }

        if ($response->failed() || ($body['status'] ?? 'ok') === 'error') {
            throw new Refused(self::reason($body, $response->status()));
        }

        return $body;
    }

    /**
     * Their errors come as `{message, errors: {field: [sentence, …]}}` or as a
     * plain list; either way one readable line.
     */
    public static function reason(array $body, int $status = 0): string
    {
        $parts = [];
        foreach ((array) ($body['errors'] ?? []) as $field => $messages) {
            foreach ((array) $messages as $message) {
                $parts[] = is_string($field) ? "{$field}: {$message}" : (string) $message;
            }
        }

        $message = trim((string) ($body['message'] ?? ''));
        $line = implode(' — ', array_filter([$message, implode('؛ ', $parts)]));

        return $line !== '' ? $line : "پاسخ نامعتبر از دیجی‌کالا (HTTP {$status}).";
    }

    /**
     * The first of several paths that holds a value — their answers wrap the
     * same field at different depths from one endpoint to the next (an image
     * id is `data.data.id` on one and `data.id` on another).
     */
    public static function pick(array $body, string ...$paths): mixed
    {
        foreach ($paths as $path) {
            $value = data_get($body, $path);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
