<?php

namespace App\Support\Digikala;

use App\Models\DigikalaSetting;

/**
 * The RSA key pair Digikala's «توکن اختصاصی» page asks for, and the token it
 * unlocks.
 *
 * Their page: «فروشنده یک جفت کلید ایجاد می‌کند، کلید خصوصی را محرمانه نزد خود
 * نگه می‌دارد و کلید عمومی را به دیجی‌کالا ارائه می‌دهد» — 4096-bit RSA, and a
 * key once registered is changed only through their support. So the pair is
 * made here, once, and `make()` refuses a second: replacing it would leave
 * Digikala locking things to a key this server no longer has.
 *
 * What their page hands back was not visible before building this, so
 * `open()` accepts each shape it can be: a token in the clear (a JWT), the
 * token locked to the public key (base64, OAEP or PKCS#1 padding — both are
 * tried), and either of those holding JSON with an `access_token`.
 */
class Keys
{
    public const BITS = 4096;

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

    /** Keep whatever Digikala's page showed, unlocked. Returns the token. */
    public function keepToken(string $pasted): string
    {
        $token = $this->open($pasted);
        DigikalaSetting::current()->forceFill(['token' => $token, 'token_saved_at' => now()])->save();

        return $token;
    }

    public function token(): ?string
    {
        return DigikalaSetting::current()->token ?: null;
    }

    public function open(string $pasted): string
    {
        $text = trim(preg_replace('/\s+/', '', $pasted) ?? '');
        if ($text === '') {
            throw new Refused('متنی گذاشته نشده است.');
        }

        if ($token = $this->tokenIn($text)) {
            return $token;
        }

        $private = DigikalaSetting::current()->private_key;
        $cipher = base64_decode(strtr($text, '-_', '+/'), true);
        if ($private && $cipher !== false && $cipher !== '') {
            foreach ([OPENSSL_PKCS1_OAEP_PADDING, OPENSSL_PKCS1_PADDING] as $padding) {
                if (@openssl_private_decrypt($cipher, $plain, $private, $padding) && ($token = $this->tokenIn(trim($plain)))) {
                    return $token;
                }
            }
        }

        throw new Refused($private
            ? 'این متن با کلید این سایت باز نشد. متن را کامل و بدون کم و زیاد از صفحهٔ دیجی‌کالا کپی کنید.'
            : 'اول کلید را بسازید و در دیجی‌کالا ثبت کنید.');
    }

    /** A token, or JSON carrying one — anything else is not one. */
    private function tokenIn(string $text): ?string
    {
        $json = json_decode($text, true);
        if (is_array($json)) {
            $found = $json['access_token'] ?? $json['token'] ?? $json['data']['access_token'] ?? null;

            return is_string($found) && $found !== '' ? $found : null;
        }

        return preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/', $text) ? $text : null;
    }
}
