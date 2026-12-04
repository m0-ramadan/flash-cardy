<?php

namespace App\Providers;

use App\Http\Interfaces\Admin\CodeInterface;
use App\Http\Interfaces\Admin\DueInterface;
use App\Http\Interfaces\Admin\PackageInterface;
use App\Http\Interfaces\Admin\SubscribeInterface;
use App\Http\Repositories\Admin\CodeRepository;
use App\Http\Repositories\Admin\DueRepository;
use App\Http\Repositories\Admin\PackageRepository;
use App\Http\Repositories\Admin\SubscribeRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CodeInterface::class, CodeRepository::class);
        $this->app->bind(DueInterface::class, DueRepository::class);
        $this->app->bind(PackageInterface::class, PackageRepository::class);
        $this->app->bind(SubscribeInterface::class, SubscribeRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Pagination\Paginator::useBootstrapFive();

        // Ensure every newly created user automatically gets a wallet with base currency
        \App\Models\User::created(static function (\App\Models\User $user): void {
            try {
                \App\Models\Wallet\UserWallet::firstOrCreate(
                    ['user_id' => $user->id],
                    [
                        'balance' => 0,
                        'held_balance' => 0,
                        'currency' => config('commerce.base_currency', 'EGP'),
                    ]
                );
            } catch (\Throwable $e) {
                // never block user creation
            }
        });

        // Any change to catalogue/settings data invalidates the public API
        // response cache (App\Http\Middleware\CacheApiResponse).
        $bump = static function (): void {
            try {
                if (!\Illuminate\Support\Facades\Cache::has('api_cache_version')) {
                    \Illuminate\Support\Facades\Cache::forever('api_cache_version', 1);
                }
                \Illuminate\Support\Facades\Cache::increment('api_cache_version');
            } catch (\Throwable $e) {
                // never block a save because of the cache
            }
        };

        foreach ([
            \App\Models\Product::class,
            \App\Models\ProductSerial::class,
            \App\Models\Category::class,
            \App\Models\Setting::class,
            \App\Models\SocialMedia::class,
            \App\Models\Ads::class,
            \App\Models\Banner::class,
            \App\Models\BannerItem::class,
            \App\Models\Language::class,
            \App\Models\StaticPage::class,
            \App\Models\PaymentMethod::class,
            \App\Models\Discount::class,
            \App\Models\Offer::class,
            \App\Models\SliderSetting::class,
        ] as $model) {
            if (class_exists($model)) {
                $model::saved($bump);
                $model::deleted($bump);
            }
        }
    }
}
