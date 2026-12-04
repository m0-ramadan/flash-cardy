<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CouponUsage;
use App\Models\Like4AppPurchase;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\Refund;
use App\Models\User;
use App\Models\Wallet\UserWallet;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $periodType = (string) $request->get('period_type', 'custom');
        $preset = (string) $request->get('preset', '');
        $currentYear = (int) now()->year;
        $years = range($currentYear, max(2021, $currentYear - 5));

        $fromMonth = (string) $request->get('from_month', now()->startOfYear()->format('Y-m'));
        $toMonth = (string) $request->get('to_month', now()->format('Y-m'));
        $fromYear = (int) $request->get('from_year', $currentYear);
        $toYear = (int) $request->get('to_year', $currentYear);

        if ($preset !== '') {
            $periodType = 'custom';
            [$from, $to] = match ($preset) {
                'today' => [now()->startOfDay(), now()->endOfDay()],
                '7d' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
                '30d' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
                'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
                'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
                'this_year' => [now()->startOfYear(), now()->endOfYear()],
                'all' => [Carbon::create(2020, 1, 1)->startOfDay(), now()->endOfDay()],
                default => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            };
        } elseif ($periodType === 'month') {
            $from = Carbon::createFromFormat('Y-m', $fromMonth)->startOfMonth();
            $to = Carbon::createFromFormat('Y-m', $toMonth)->endOfMonth();
        } elseif ($periodType === 'year') {
            $y1 = min($fromYear, $toYear);
            $y2 = max($fromYear, $toYear);
            $fromYear = $y1;
            $toYear = $y2;
            $from = Carbon::create($y1, 1, 1)->startOfDay();
            $to = Carbon::create($y2, 12, 31)->endOfDay();
        } else {
            $periodType = 'custom';
            $from = $request->date('from')?->startOfDay() ?? now()->subDays(29)->startOfDay();
            $to = $request->date('to')?->endOfDay() ?? now()->endOfDay();
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $paidStatuses = ['paid', 'finished', 'confirmed', 'success'];
        $paidTx = PaymentTransaction::query()
            ->whereIn('status', $paidStatuses)
            ->whereBetween('paid_at', [$from, $to]);

        $revenue = (float) (clone $paidTx)->sum('original_amount');
        $paidOrders = (clone $paidTx)->distinct('order_id')->count('order_id');
        $refundTotal = (float) Refund::where('status', Refund::STATUS_REFUNDED)
            ->whereBetween('processed_at', [$from, $to])
            ->sum('amount');

        $stats = [
            'revenue' => $revenue,
            'net_revenue' => max(0.0, $revenue - $refundTotal),
            'paid_orders' => $paidOrders,
            'all_orders' => Order::whereBetween('created_at', [$from, $to])->count(),
            'unpaid_orders' => Order::whereBetween('created_at', [$from, $to])
                ->whereNotIn('status_payment', ['paid', 'partially_refunded', 'refunded'])
                ->count(),
            'refund_total' => $refundTotal,
            'refund_count' => Refund::whereBetween('created_at', [$from, $to])->count(),
            'customers' => User::whereBetween('created_at', [$from, $to])->count(),
            'wallet_balance' => (float) UserWallet::sum('balance'),
            'wallet_held' => (float) UserWallet::sum('held_balance'),
            'coupon_uses' => class_exists(CouponUsage::class) ? CouponUsage::whereBetween('created_at', [$from, $to])->count() : 0,
            'like4app_failures' => Like4AppPurchase::where('status', Like4AppPurchase::STATUS_FAILED)
                ->whereBetween('updated_at', [$from, $to])
                ->count(),
            'stock_alerts' => Product::where('track_stock', true)
                ->whereRaw('(stock - COALESCE(reserved_stock,0)) <= 5')
                ->count(),
        ];

        $gateways = PaymentTransaction::select('gateway', 'status', DB::raw('COUNT(*) total'))
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('gateway', 'status')
            ->orderBy('gateway')
            ->get();

        // Group chart by month if range > 92 days, otherwise by day
        $groupByMonth = $from->diffInDays($to) > 92;
        if ($groupByMonth) {
            $salesSeries = PaymentTransaction::selectRaw("DATE_FORMAT(paid_at, '%Y-%m') period, SUM(original_amount) revenue, COUNT(DISTINCT order_id) orders")
                ->whereIn('status', $paidStatuses)
                ->whereBetween('paid_at', [$from, $to])
                ->groupByRaw("DATE_FORMAT(paid_at, '%Y-%m')")
                ->orderBy('period')
                ->get();
        } else {
            $salesSeries = PaymentTransaction::selectRaw('DATE(paid_at) period, SUM(original_amount) revenue, COUNT(DISTINCT order_id) orders')
                ->whereIn('status', $paidStatuses)
                ->whereBetween('paid_at', [$from, $to])
                ->groupByRaw('DATE(paid_at)')
                ->orderBy('period')
                ->get();
        }

        $topProducts = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('orders.status_payment', ['paid', 'partially_refunded', 'refunded'])
            ->whereBetween('orders.paid_at', [$from, $to])
            ->select('products.id', 'products.name', DB::raw('SUM(order_items.quantity) quantity'), DB::raw('SUM(order_items.total_price) revenue'))
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('revenue')
            ->limit(20)
            ->get();

        $topCategories = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->whereIn('orders.status_payment', ['paid', 'partially_refunded', 'refunded'])
            ->whereBetween('orders.paid_at', [$from, $to])
            ->select('categories.id', 'categories.name', DB::raw('SUM(order_items.quantity) quantity'), DB::raw('SUM(order_items.total_price) revenue'))
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->limit(20)
            ->get();

        $baseCurrency = (string) config('commerce.base_currency', 'EGP');

        return view('Admin.reports.index', compact(
            'stats',
            'gateways',
            'salesSeries',
            'topProducts',
            'topCategories',
            'from',
            'to',
            'periodType',
            'preset',
            'fromMonth',
            'toMonth',
            'fromYear',
            'toYear',
            'years',
            'baseCurrency'
        ));
    }
}
