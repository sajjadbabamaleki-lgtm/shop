<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DigikalaOrder;
use App\Models\DigikalaOrderItem;
use App\Support\Digikala\Client;
use App\Support\Digikala\Orders;
use App\Support\Digikala\Refused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The day-to-day half of Digikala, in this panel: their orders (which this
 * shop ships itself), the questions shoppers ask under its products, and the
 * shop's tickets with Digikala's support.
 *
 * Orders are copied here (`Orders::pull()`) because they move the shelf and a
 * movement needs a row to point at. Questions and tickets are read from
 * Digikala each time their page opens and never stored: nothing here acts on
 * them, and a copy would be one more thing that can disagree with the
 * original. Digikala offers no way to read a private message from a shopper —
 * a customer reaches a seller there through the product's questions — so
 * there is nothing more to bring in.
 */
class DigikalaDeskController extends Controller
{
    public function orders(Request $request): View
    {
        $show = $request->query('show', 'open');

        $orders = DigikalaOrder::query()
            ->with('items.variant.product')
            ->when($show === 'open', fn ($q) => $q->where('is_cancelled', false)->whereIn('next_status', ['processing', 'processed']))
            ->orderByDesc('shipment_id')
            ->paginate(30)
            ->withQueryString();

        DigikalaOrder::query()->whereNull('seen_at')->update(['seen_at' => now()]);

        return view('admin.digikala-orders', [
            'orders' => $orders,
            'show' => $show,
            'configured' => app(Client::class)->configured(),
        ]);
    }

    public function pull(Orders $orders): RedirectResponse
    {
        try {
            $new = $orders->pull();
        } catch (Refused $e) {
            return back()->withErrors(['digikala' => 'دیجی‌کالا جواب نداد: '.$e->getMessage()]);
        }

        return back()->with('status', $new ? fa_number($new).' سفارش تازه از دیجی‌کالا آمد.' : 'سفارش تازه‌ای نیست.');
    }

    public function advance(Request $request, DigikalaOrder $order, Orders $orders): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_keys(DigikalaOrder::STEPS))],
            'verification_code' => ['nullable', 'string', 'max:12'],
        ]);

        return $this->act(fn () => $orders->advance($order, $data['status'], $data['verification_code'] ?? null), $order, $orders,
            'وضعیت سفارش در دیجی‌کالا شد «'.DigikalaOrder::STEPS[$data['status']].'».');
    }

    public function track(Request $request, DigikalaOrder $order, Orders $orders): RedirectResponse
    {
        $code = strtoupper(trim(latin_digits((string) $request->validate(['tracking_code' => ['required', 'string', 'max:40']])['tracking_code'])));

        return $this->act(fn () => $orders->track($order, $code), $order, $orders, 'کد رهگیری به دیجی‌کالا رفت.');
    }

    public function cancel(Request $request, DigikalaOrder $order, DigikalaOrderItem $item, Orders $orders): RedirectResponse
    {
        abort_unless($item->digikala_order_id === $order->id, 404);
        $reason = (int) $request->validate(['reason_id' => ['required', 'integer', 'min:1']])['reason_id'];

        return $this->act(fn () => $orders->cancel($order, $item, $reason), $order, $orders, 'لغو «'.$item->title.'» به دیجی‌کالا اعلام شد.');
    }

    private function act(callable $call, DigikalaOrder $order, Orders $orders, string $done): RedirectResponse
    {
        try {
            $call();
        } catch (Refused $e) {
            return back()->withErrors(['digikala' => 'دیجی‌کالا نپذیرفت: '.$e->getMessage()]);
        }

        // Their answer is the state: read it back rather than assume it.
        try {
            $orders->refresh($order);
        } catch (Refused) {
            // The action went through; the list catches up on the next pull.
        }

        return back()->with('status', $done);
    }

    public function questions(Request $request, Client $client): View
    {
        $page = max(1, (int) $request->query('page', 1));
        $questions = [];
        $pages = 1;
        $problem = null;

        try {
            $answer = $client->get('/open-api/v1/questions', ['page' => $page, 'size' => 30, 'sort' => 'id', 'order' => 'desc']);
            $questions = (array) data_get($answer, 'data.items', []);
            $pages = max(1, (int) data_get($answer, 'data.pager.total_pages', 1));
        } catch (Refused $e) {
            $problem = $e->getMessage();
        }

        return view('admin.digikala-questions', compact('questions', 'page', 'pages', 'problem'));
    }

    public function answer(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate([
            'question_id' => ['required', 'integer', 'min:1'],
            'answer' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $client->post('/open-api/v1/questions/answer', ['question_id' => (int) $data['question_id'], 'answer' => trim($data['answer'])]);
        } catch (Refused $e) {
            return back()->withInput()->withErrors(['answer' => 'دیجی‌کالا جواب را نپذیرفت: '.$e->getMessage()]);
        }

        return back()->with('status', 'جواب فرستاده شد. دیجی‌کالا آن را بررسی می‌کند و بعد زیر کالا نشان می‌دهد.');
    }

    public function tickets(Client $client): View
    {
        $tickets = [];
        $problem = null;

        try {
            $tickets = (array) data_get($client->get('/open-api/v1/tickets/requests', ['page' => 1, 'size' => 30, 'sort' => 'id', 'order' => 'desc']), 'data.items', []);
        } catch (Refused $e) {
            $problem = $e->getMessage();
        }

        return view('admin.digikala-tickets', compact('tickets', 'problem'));
    }

    public function ticket(int $ticket, Client $client): View
    {
        $messages = [];
        $meta = [];
        $problem = null;

        try {
            $answer = $client->get("/open-api/v1/tickets/requests/{$ticket}/messages", ['page' => 1, 'size' => 100]);
            $messages = (array) data_get($answer, 'data.items', []);
            $meta = (array) data_get($answer, 'data.meta_data.ticketing_request', []);
        } catch (Refused $e) {
            $problem = $e->getMessage();
        }

        return view('admin.digikala-ticket', compact('ticket', 'messages', 'meta', 'problem'));
    }

    public function reply(Request $request, int $ticket, Client $client): RedirectResponse
    {
        $body = trim((string) $request->validate(['body' => ['required', 'string', 'max:4000']])['body']);

        try {
            $client->post("/open-api/v1/tickets/requests/{$ticket}/messages", ['body' => e($body)]);
        } catch (Refused $e) {
            return back()->withInput()->withErrors(['body' => 'دیجی‌کالا پیام را نپذیرفت: '.$e->getMessage()]);
        }

        return back()->with('status', 'پیام به پشتیبانی دیجی‌کالا رفت.');
    }
}
