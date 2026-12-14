<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendOrderPaidEmailsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $orderId) {}

    public function handle(): void
    {
        $order = Order::with(['items.product', 'user'])->find($this->orderId);
        if (!$order) {
            return;
        }

        try {
            $currency = $order->currency ?: config('commerce.base_currency', 'EGP');
            $itemLines = $order->items->map(function ($it, $idx) use ($currency) {
                $name = is_array($it->product?->name)
                    ? ($it->product->name['ar'] ?? reset($it->product->name))
                    : ($it->product?->name ?? 'منتج');
                return ($idx + 1) . ". {$name} × {$it->quantity} = " . number_format((float) $it->total_price, 2) . " {$currency}";
            })->implode("\n");

            $adminEmail = config('mail.admin_email', config('mail.from.address', 'info@flashicard.com'));
            if ($adminEmail) {
                $adminBody = "تم تأكيد دفع طلب جديد على متجر FlashiCard:\n\n"
                    . "رقم الطلب: #{$order->order_number}\n"
                    . "العميل: " . ($order->customer_name ?: $order->user?->name ?: 'غير محدد') . "\n"
                    . "البريد الإلكتروني: " . ($order->customer_email ?: $order->user?->email ?: 'غير محدد') . "\n"
                    . "الهاتف: " . ($order->customer_phone ?: $order->user?->phone ?: 'غير محدد') . "\n"
                    . "الإجمالي المدفوع: " . number_format((float) $order->total_amount, 2) . " {$currency}\n\n"
                    . "المنتجات:\n{$itemLines}\n\n"
                    . "رابط الطلب في لوحة التحكم:\n" . url('/admin/orders/' . $order->id);

                Mail::raw($adminBody, function ($m) use ($adminEmail, $order) {
                    $m->to($adminEmail)->subject("طلب مدفوع جديد #{$order->order_number} - FlashiCard");
                });
            }

            $customerEmail = $order->customer_email ?: $order->user?->email;
            if ($customerEmail && filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
                $customerName = $order->customer_name ?: $order->user?->name ?: 'عميلنا العزيز';
                $customerBody = "مرحباً {$customerName}،\n\n"
                    . "تم استلام وتأكيد دفع طلبك بنجاح على متجر FlashiCard.\n\n"
                    . "رقم الطلب: #{$order->order_number}\n"
                    . "الإجمالي المدفوع: " . number_format((float) $order->total_amount, 2) . " {$currency}\n\n"
                    . "تفاصيل الطلب:\n{$itemLines}\n\n"
                    . "يمكنك متابعة طلبك والأكواد الرقمية من حسابك على الموقع.\n"
                    . "شكراً لتسوقك معنا!\nفريق FlashiCard";

                Mail::raw($customerBody, function ($m) use ($customerEmail, $order) {
                    $m->to($customerEmail)->subject("تأكيد طلبك #{$order->order_number} - FlashiCard");
                });
            }
        } catch (\Throwable $e) {
            Log::warning('SendOrderPaidEmailsJob failed', [
                'order_id' => $this->orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
