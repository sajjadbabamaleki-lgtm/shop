<?php

namespace App\Support\Digikala;

use App\Models\DigikalaSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * The RSA key pair Digikala's «توکن اختصاصی» page asks for, and the tokens
 * it leads to.
 *
 * Their page: «فروشنده یک جفت کلید ایجاد می‌کند، کلید خصوصی را محرمانه نزد خود
 * نگه می‌دارد و کلید عمومی را به دیجی‌کالا ارائه می‌دهد» — 4096-bit RSA, and a
 * key once registered is changed only through their support. So the pair is
 * made here, once, and `make()` refuses a second.
 *
 * Then, read off their «اعتبارسنجی» dialog (2026-12-14): «کد اعتبارسنجی را
 * کپی کرده و پس از رمزگشایی کردن (base64 و private_key خود) مقدار نهایی را از
 * طریق سرورتان برای API توکن ارسال کرده و توکن مربوطه را دریافت نمایید». The
 * code is pasted into the panel, unlocked here, and traded at
 * `/open-api/v1/auth/token` for an access token and a refresh token; when the
 * access token lapses `/auth/refresh-token` mints the next pair («always
 * rewrite it when you get this»). Padding is not stated, so OAEP and PKCS#1
 * are both tried. A bare JWT or token JSON is still accepted as it is.
 */
class Keys
{
    public const BITS = 4096;

    /** Refresh this long before the access token's stated expiry. */
    private const MARGIN_SECONDS = 300;

    public function exists(): bool
    {
        return (string) DigikalaSetting::current()->public_key !== '';
    }

    public function publicKey(): ?string
    {
        return DigikalaSetting::current()->public_key ?: null;
    }

    public function make(): string
    {
        $settings = DigikalaSetting::current();
        if ((string) $settings->public_key !== '') {
            throw new Refused('کلید از قبل ساخته شده است. ساختن کلید تازه اتصالی را که دیجی‌کالا با کلید قبلی ساخته باطل می‌کند.');
        }

        $pair = openssl_pkey_new(['private_key_bits' => self::BITS, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($pair === false || ! openssl_pkey_export($pair, $private)) {
            throw new Refused('ساختن کلید روی سرور انجام نشد.');
        }

        $public = openssl_pkey_get_details($pair)['key'];
        $settings->forceFill(['private_key' => $private, 'public_key' => $public])->save();

        return $public;
    }

    /**
     * Take what was pasted from Digikala's page — the locked validation code,
     * or a token — and leave the shop connected. Returns the access token.
     */
    public function keepToken(string $pasted): string
    {
        $text = trim(preg_replace('/\s+/', '', $pasted) ?? '');
        if ($text === '') {
            throw new Refused('متنی گذاشته نشده است.');
        }

        if ($token = $this->tokenIn($text)) {
            return $this->store(['access_token' => $token]);
        }

        $plain = $this->unlock($text);
        if ($token = $this->tokenIn($plain)) {
            return $this->store(['access_token' => $token]);
        }

        return $this->store($this->ask('/open-api/v1/auth/token', ['authorization_code' => $plain]));
    }

    /** The access token to send, refreshed first when it has lapsed or is about to. */
    public function token(): ?string
    {
        $settings = DigikalaSetting::current();
        if (! $settings->token) {
            return null;
        }

        $lapsing = $settings->access_expires_at && $settings->access_expires_at->lte(now()->addSeconds(self::MARGIN_SECONDS));
        if ($lapsing && $settings->refresh_token) {
            try {
                return $this->refresh();
            } catch (Refused) {
                // Fall through: the old one is all there is, and the call will say why.
            }
        }

        return $settings->token;
    }

    /** Trade the refresh token for a new pair. `$force` when Digikala has just refused the current one. */
    public function refresh(bool $force = false): string
    {
        return DB::transaction(function () use ($force) {
            $settings = DigikalaSetting::query()->lockForUpdate()->firstOrFail();
            if (! $settings->refresh_token) {
                throw new Refused('توکن تازه‌سازی ذخیره نشده است؛ کد اعتبارسنجی را دوباره از دیجی‌کالا بگذارید.');
            }

            // Another request may have refreshed while this one waited for the lock.
            if (! $force && $settings->access_expires_at && $settings->access_expires_at->gt(now()->addSeconds(self::MARGIN_SECONDS))) {
                return $settings->token;
            }

            return $this->store($this->ask('/open-api/v1/auth/refresh-token', [
                'access_token' => $settings->token,
                'refresh_token' => $settings->refresh_token,
            ]));
        });
    }

    public function canRefresh(): bool
    {
        return (bool) DigikalaSetting::current()->refresh_token;
    }

    private function unlock(string $text): string
    {
        $private = DigikalaSetting::current()->private_key;
        if (! $private) {
            throw new Refused('اول کلید را بسازید و در دیجی‌کالا ثبت کنید.');
        }

        $cipher = base64_decode(strtr($text, '-_', '+/'), true);
        if ($cipher !== false && $cipher !== '') {
            foreach ([OPENSSL_PKCS1_OAEP_PADDING, OPENSSL_PKCS1_PADDING] as $padding) {
                // Printable text only: OpenSSL 3's implicit rejection answers a
                // PKCS#1 v1.5 ciphertext locked to some other key with random
                // bytes rather than an error, and those must not be sent on.
                if (@openssl_private_decrypt($cipher, $plain, $private, $padding) && preg_match('/^[\x20-\x7E]+$/', trim($plain))) {
                    return trim($plain);
                }
            }
        }

        throw new Refused('این متن با کلید این سایت باز نشد. «کد اعتبارسنجی» را کامل و بدون کم و زیاد از صفحهٔ دیجی‌کالا کپی کنید.');
    }

    /** @return array<string, mixed> */
    private function ask(string $path, array $body): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('services.digikala.base_url'), '/'))
                ->acceptJson()->asJson()->timeout(30)->connectTimeout(10)
                ->post($path, $body);
        } catch (ConnectionException $e) {
            throw new Refused('به دیجی‌کالا وصل نشد: '.$e->getMessage());
        }

        $json = $response->json();
        $data = is_array($json) ? ($json['data'] ?? []) : [];
        if ($response->failed() || ! is_array($data) || ! is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            throw new Refused('دیجی‌کالا توکن نداد: '.Client::reason(is_array($json) ? $json : [], $response->status()));
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    private function store(array $data): string
    {
        $expiry = function ($value): ?Carbon {
            $date = is_array($value) ? ($value['date'] ?? null) : $value;
            if (! is_string($date) || $date === '') {
                return null;
            }
            $zone = is_array($value) && is_string($value['timezone'] ?? null) ? $value['timezone'] : 'Asia/Tehran';
            try {
                return Carbon::parse($date, $zone)->utc();
            } catch (\Throwable) {
                return null;
            }
        };

        $settings = DigikalaSetting::current();
        $settings->forceFill([
            'token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'] ?? ($settings->refresh_token ?: null),
            'access_expires_at' => $expiry($data['access_token_expires_at'] ?? null),
            'refresh_expires_at' => $expiry($data['refresh_token_expires_at'] ?? null) ?? $settings->refresh_expires_at,
            'token_saved_at' => now(),
        ])->save();

        return (string) $data['access_token'];
    }

    /** A token, or JSON carrying one — anything else is not one. */
    private function tokenIn(string $text): ?string
    {
        $json = json_decode($text, true);
        if (is_array($json)) {
            $found = $json['access_token'] ?? $json['token'] ?? $json['data']['access_token'] ?? null;

            return is_string($found) && $found !== '' ? $found : null;
        }

        return preg_match('/^eyJ[A-Za-z0-9_-]*\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $text) ? $text : null;
    }
}
