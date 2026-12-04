<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TransactionalMail;
use App\Models\OrderItem;
use App\Services\Fulfillment\LocalSerialFulfillmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class OrderSerialController extends Controller
{
    public function __construct(private LocalSerialFulfillmentService $serials) {}

    public function assignAvailable(OrderItem $item, Request $request)
    {
        $item->load('order.user', 'product');
        $result = $this->serials->fulfillItem($item, true);
        $order = $item->order->fresh(['items.product', 'user']);
        $this->serials->syncOrderStatus($order);

        if (($result['assigned'] ?? 0) > 0) {
            $this->notifyCustomer($item->fresh(['order.user', 'product']));
        }

        if (!($result['success'] ?? false)) {
            return back()->with('warning', 'تم تخصيص الأكواد المتاحة، لكن ما زالت هناك أكواد ناقصة. يمكنك إضافتها من نفس الطلب.');
        }

        return back()->with('success', 'تم تخصيص وإرسال الأكواد المتاحة للعميل بنجاح.');
    }

    public function addAndAssign(OrderItem $item, Request $request)
    {
        $item->load('order.user', 'product');
        $data = $request->validate([
            'code' => 'required|string|max:1000',
            'pin' => 'nullable|string|max:500',
            'expires_at' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        try {
            $result = $this->serials->addAndAssign($item, $data, auth('admin')->id());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $order = $item->order->fresh(['items.product', 'user']);
        $this->serials->syncOrderStatus($order);

        if (($result['assigned'] ?? 0) > 0) {
            $this->notifyCustomer($item->fresh(['order.user', 'product']));
        }

        return back()->with(
            ($result['success'] ?? false) ? 'success' : 'warning',
            ($result['success'] ?? false)
                ? 'تمت إضافة الكود وتوصيله للعميل بنجاح.'
                : 'تمت إضافة الكود، وما زال الطلب يحتاج أكواد إضافية.'
        );
    }

    private function notifyCustomer(OrderItem $item): void
    {
        try {
            $order = $item->order;
            $email = $order?->customer_email ?: $order?->user?->email;
            if (!$email) {
                return;
            }

            $codes = [];
            foreach ((array) ($item->serial_codes ?? []) as $entry) {
                $raw = is_array($entry) ? ($entry['serial_code'] ?? null) : $entry;
                if (!$raw) {
                    continue;
                }
                if (is_array($entry) && ($entry['source'] ?? null) === 'local') {
                    try {
                        $codes[] = Crypt::decryptString((string) $raw);
                    } catch (\Throwable $e) {
                        $codes[] = (string) $raw;
                    }
                } else {
                    $codes[] = (string) $raw;
                }
            }

            if (empty($codes)) {
                return;
            }

            $productName = is_array($item->product?->name)
                ? ($item->product->name['ar'] ?? reset($item->product->name))
                : ($item->product?->name ?? 'المنتج');

            $body = "مرحباً {$order->customer_name}،\n\n"
                . "تم تسليم أكواد طلبك رقم #{$order->order_number} بنجاح.\n"
                . "المنتج: {$productName}\n\n"
                . "الأكواد / المفاتيح:\n"
                . implode("\n", array_map(fn ($c, $i) => ($i + 1) . '. ' . $c, $codes, array_keys($codes)))
                . "\n\nيمكنك أيضاً عرض الأكواد في أي وقت من صفحة \"طلباتي\" داخل حسابك في الموقع.";

            Mail::to($email)->send(new TransactionalMail(
                'تم تسليم أكواد طلبك #' . $order->order_number,
                $body
            ));
        } catch (\Throwable $e) {
            Log::warning('Failed to email customer after serial delivery: ' . $e->getMessage(), [
                'order_id' => $item->order_id,
                'order_item_id' => $item->id,
            ]);
        }
    }
}
