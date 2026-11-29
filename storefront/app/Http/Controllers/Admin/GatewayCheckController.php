<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * «چرا درگاه اسنپ پی نمایش داده نمیشه؟» — answered from the panel.
 *
 * The instalment button is revealed by the lender's own `eligible` answer,
 * asked after the order page is drawn, and every failure on that path is
 * silent on purpose: no button, no message, nothing red. So «the button is
 * gone» looks the same whether the lender said no, refused the credentials,
 * refused this server's address or never answered — and the only thing that
 * tells those apart is `php artisan payment:test`, which needs the Liara
 * console. This is that command, run from a screen the owner can open on a
 * telephone, with its output printed as it is.
 *
 * It writes nothing (the command opens no payment row and asks only what a
 * real order page asks). Platform administrators only — the owner and
 * `admin`, through `platform.enquiry.manage` — and never a branch's staff,
 * because the output carries the server's outgoing address and the shape of
 * the merchant credentials. It was the owner's alone at first, and the
 * person who needed it signs in as `admin`: «کو بررسی درگاه پرداخت؟».
 */
class GatewayCheckController extends Controller
{
    public function show(Request $request): View
    {
        $output = null;
        $toman = null;

        if ($request->isMethod('post')) {
            $digits = preg_replace('/\D/', '', latin_digits((string) $request->input('amount')));
            $toman = $digits === '' ? 255_000 : max(1_000, min((int) $digits, 1_000_000_000));

            try {
                Artisan::call('payment:test', ['--amount' => $toman * 10]);
                $output = Artisan::output();
            } catch (Throwable $e) {
                $output = 'اجرای بررسی خطا داد: '.$e->getMessage();
            }
        }

        return view('admin.gateway-check', ['output' => $output, 'toman' => $toman]);
    }
}
