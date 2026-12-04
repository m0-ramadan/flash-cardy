<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DiscountController extends Controller
{
    public function index(Request $request)
    {
        $globalDiscount = json_decode((string) Setting::where('key', 'global_discount')->value('value'), true);
        if (!is_array($globalDiscount)) {
            $globalDiscount = ['active' => false, 'type' => 'percentage', 'value' => 0];
        }

        $discountedProducts = Product::with('discount')
            ->where(function ($q) {
                $q->where('has_discount', 1)
                    ->orWhereHas('discount', fn ($d) => $d->where('is_active', 1));
            })
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        $allProducts = Product::where('status_id', 1)
            ->select('id', 'name', 'price', 'sku')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $baseCurrency = (string) config('commerce.base_currency', 'EGP');

        return view('Admin.discounts.index', compact(
            'globalDiscount',
            'discountedProducts',
            'allProducts',
            'baseCurrency'
        ));
    }

    public function applyGlobal(Request $request)
    {
        $data = $request->validate([
            'discount_type' => 'required|in:percentage,fixed',
            'discount_value' => 'required|numeric|min:0.01',
        ]);

        if ($data['discount_type'] === 'percentage' && (float) $data['discount_value'] > 100) {
            return back()->with('error', 'نسبة الخصم لا يمكن أن تتجاوز 100%.');
        }

        $count = 0;
        DB::transaction(function () use ($data, &$count) {
            Product::where('status_id', 1)->chunkById(200, function ($products) use ($data, &$count) {
                foreach ($products as $product) {
                    if ($data['discount_type'] === 'fixed' && (float) $data['discount_value'] >= (float) $product->price) {
                        continue;
                    }
                    $product->update(['has_discount' => 1]);
                    $product->discount()->updateOrCreate(
                        [],
                        [
                            'discount_type' => $data['discount_type'],
                            'discount_value' => $data['discount_value'],
                            'is_active' => 1,
                        ]
                    );
                    $count++;
                }
            });

            Setting::updateOrCreate(
                ['key' => 'global_discount'],
                ['value' => json_encode([
                    'active' => true,
                    'type' => $data['discount_type'],
                    'value' => (float) $data['discount_value'],
                ])]
            );
        });

        return back()->with('success', "تم تطبيق الخصم العام بنجاح على {$count} منتج نشط.");
    }

    public function removeGlobal()
    {
        DB::transaction(function () {
            Discount::query()->delete();
            Product::where('has_discount', 1)->update(['has_discount' => 0]);
            Setting::updateOrCreate(
                ['key' => 'global_discount'],
                ['value' => json_encode(['active' => false, 'type' => 'percentage', 'value' => 0])]
            );
        });

        return back()->with('success', 'تم إلغاء الخصم العام وإزالة الخصومات من جميع المنتجات.');
    }

    public function storeProduct(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|exists:products,id',
            'discount_type' => 'required|in:percentage,fixed',
            'discount_value' => 'required|numeric|min:0.01',
        ]);

        $product = Product::findOrFail($data['product_id']);

        if ($data['discount_type'] === 'percentage' && (float) $data['discount_value'] > 100) {
            return back()->with('error', 'نسبة الخصم لا يمكن أن تتجاوز 100%.');
        }
        if ($data['discount_type'] === 'fixed' && (float) $data['discount_value'] >= (float) $product->price) {
            return back()->with('error', 'الخصم الثابت يجب أن يكون أقل من سعر المنتج.');
        }

        DB::transaction(function () use ($product, $data) {
            $product->update(['has_discount' => 1]);
            $product->discount()->updateOrCreate(
                [],
                [
                    'discount_type' => $data['discount_type'],
                    'discount_value' => $data['discount_value'],
                    'is_active' => 1,
                ]
            );
        });

        return back()->with('success', 'تم تطبيق الخصم على المنتج بنجاح.');
    }

    public function destroyProduct(Product $product)
    {
        DB::transaction(function () use ($product) {
            $product->discount()?->delete();
            $product->update(['has_discount' => 0]);
        });

        return back()->with('success', 'تمت إزالة الخصم من المنتج بنجاح.');
    }
}
