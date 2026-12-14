<?php

namespace App\Http\Controllers;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EzyAiCopilotController
{
    private function ensureTables(): void
    {
        if (! Schema::hasTable('ezyai_conversations')) {
            Schema::create('ezyai_conversations', function (Blueprint $table) {
                $table->string('id', 64)->primary();
                $table->string('owner_id', 64)->index();
                $table->string('title', 255)->default('New Conversation');
                $table->boolean('archived')->default(false);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('ezyai_messages')) {
            Schema::create('ezyai_messages', function (Blueprint $table) {
                $table->id();
                $table->string('conversation_id', 64)->index();
                $table->unsignedBigInteger('reply_to_message_id')->nullable()->index();
                $table->string('role', 20);
                $table->longText('content');
                $table->longText('structured_json')->nullable();
                $table->integer('tokens')->default(0);
                $table->timestamp('created_at')->useCurrent();
            });
        } elseif (! Schema::hasColumn('ezyai_messages', 'reply_to_message_id')) {
            Schema::table('ezyai_messages', function (Blueprint $table) {
                $table->unsignedBigInteger('reply_to_message_id')->nullable()->index()->after('conversation_id');
            });
        }
        if (! Schema::hasTable('ezyai_approvals')) {
            Schema::create('ezyai_approvals', function (Blueprint $table) {
                $table->string('token', 64)->primary();
                $table->string('owner_id', 64)->index();
                $table->string('action_type', 64);
                $table->string('entity', 64);
                $table->string('record_id', 64)->nullable();
                $table->longText('current_json')->nullable();
                $table->longText('proposed_json');
                $table->string('consequences', 500)->nullable();
                $table->string('status', 20)->default('pending');
                $table->timestamp('expires_at');
                $table->timestamp('executed_at')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('ezyai_audit_logs')) {
            Schema::create('ezyai_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->string('owner_id', 64)->index();
                $table->string('action', 64);
                $table->string('entity', 64);
                $table->string('record_id', 64)->nullable();
                $table->longText('before_json')->nullable();
                $table->longText('after_json')->nullable();
                $table->string('status', 32)->default('executed');
                $table->timestamp('created_at')->useCurrent();
            });
        }
        if (! Schema::hasTable('ezyai_settings')) {
            Schema::create('ezyai_settings', function (Blueprint $table) {
                $table->string('key', 64)->primary();
                $table->text('value')->nullable();
                $table->timestamp('updated_at')->useCurrent();
            });
        }
    }

    private function ownerId(): string
    {
        $id = auth('admin')->id() ?? auth()->id();
        return 'admin_' . ($id ?? '0');
    }

    private function loadSettings(): array
    {
        $this->ensureTables();
        $defaults = [
            'enabled' => true,
            'floating_widget' => true,
            'full_page' => true,
            'permission_mode' => 'READ_ONLY',
            'allow_create' => false,
            'allow_update' => false,
            'allow_delete' => false,
            'allow_exports' => true,
            'allowed_modules' => ['products', 'categories', 'orders', 'customers', 'discounts', 'reports'],
            'token_budget_daily' => 100000,
            'rate_limit_per_min' => 30,
        ];
        $rows = DB::table('ezyai_settings')->pluck('value', 'key')->all();
        foreach ($rows as $k => $v) {
            $decoded = json_decode((string) $v, true);
            $defaults[$k] = (json_last_error() === JSON_ERROR_NONE) ? $decoded : $v;
        }
        return $defaults;
    }

    private function computeMetrics(): array
    {
        $hasOrders = Schema::hasTable('orders');
        $hasProducts = Schema::hasTable('products');
        $hasCategories = Schema::hasTable('categories');
        $hasUsers = Schema::hasTable('users');
        $hasDiscounts = Schema::hasTable('discounts');
        $hasOrderItems = Schema::hasTable('order_items');

        $unavailable = [];
        $counts = [
            'categories' => $hasCategories ? DB::table('categories')->count() : null,
            'products' => $hasProducts ? DB::table('products')->count() : null,
            'discounts' => $hasDiscounts ? DB::table('discounts')->count() : null,
            'customers' => $hasUsers ? DB::table('users')->count() : null,
            'orders' => $hasOrders ? DB::table('orders')->count() : null,
            'order_items' => $hasOrderItems ? DB::table('order_items')->count() : null,
        ];
        foreach ($counts as $k => $v) {
            if ($v === null) {
                $unavailable[] = "{$k} (table not present in application schema)";
            }
        }

        $financials = [
            'gross_order_value_egp' => $hasOrders ? 0.0 : null,
            'non_cancelled_order_value_egp' => $hasOrders ? 0.0 : null,
            'collected_revenue_egp' => $hasOrders ? 0.0 : null,
            'refunded_cancelled_egp' => $hasOrders ? 0.0 : null,
            'total_discounts_egp' => $hasOrders ? 0.0 : null,
        ];
        $monthly = [];
        $bestMonth = null;
        $byStatus = [];
        $topProducts = [];
        $topCustomers = [];
        $dateRange = ['from' => null, 'to' => null];

        if ($hasOrders) {
            $financials['gross_order_value_egp'] = round((float) DB::table('orders')->sum('total_amount'), 2);
            $financials['non_cancelled_order_value_egp'] = round((float) DB::table('orders')->where('status', '!=', 'cancelled')->sum('total_amount'), 2);
            $financials['collected_revenue_egp'] = round((float) DB::table('orders')->where('status_payment', 'paid')->sum('total_amount'), 2);
            $financials['refunded_cancelled_egp'] = round((float) DB::table('orders')->where('status', 'cancelled')->sum('total_amount'), 2);
            $financials['total_discounts_egp'] = round((float) DB::table('orders')->sum('discount_amount'), 2);

            $dateRange['from'] = DB::table('orders')->min('created_at');
            $dateRange['to'] = DB::table('orders')->max('created_at');

            $byStatus = DB::table('orders')
                ->selectRaw('status, COUNT(*) as count, ROUND(SUM(total_amount), 2) as total_egp')
                ->groupBy('status')
                ->orderByDesc('total_egp')
                ->get()
                ->map(fn ($r) => (array) $r)
                ->all();

            $rawMonthly = DB::table('orders')
                ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as orders, ROUND(SUM(total_amount), 2) as total_egp")
                ->groupBy('month')
                ->orderBy('month')
                ->get()
                ->map(fn ($r) => ['month' => $r->month, 'orders' => (int) $r->orders, 'total_egp' => (float) $r->total_egp])
                ->all();

            $prev = null;
            foreach ($rawMonthly as $row) {
                $growth = ($prev !== null && $prev > 0) ? round((($row['total_egp'] - $prev) / $prev) * 100, 2) : null;
                $row['mom_growth_pct'] = $growth;
                $monthly[] = $row;
                if ($bestMonth === null || $row['total_egp'] > $bestMonth['total_egp']) {
                    $bestMonth = $row;
                }
                $prev = $row['total_egp'];
            }

            if ($hasOrderItems && $hasProducts) {
                $topProducts = DB::table('order_items')
                    ->join('products', 'products.id', '=', 'order_items.product_id')
                    ->selectRaw('products.id, products.sku, products.name, SUM(order_items.quantity) as units_sold, ROUND(SUM(order_items.total_price), 2) as revenue_egp')
                    ->groupBy('products.id', 'products.sku', 'products.name')
                    ->orderByDesc('revenue_egp')
                    ->limit(5)
                    ->get()
                    ->map(fn ($r) => (array) $r)
                    ->all();
            }

            if ($hasUsers) {
                $topCustomers = DB::table('orders')
                    ->join('users', 'users.id', '=', 'orders.user_id')
                    ->selectRaw('users.id, users.name, users.email, COUNT(orders.id) as orders_count, ROUND(SUM(orders.total_amount), 2) as total_spent_egp')
                    ->groupBy('users.id', 'users.name', 'users.email')
                    ->orderByDesc('total_spent_egp')
                    ->limit(5)
                    ->get()
                    ->map(fn ($r) => (array) $r)
                    ->all();
            }
        }

        return [
            'date_range' => $dateRange,
            'counts' => $counts,
            'unavailable_metrics' => $unavailable,
            'financials' => $financials,
            'best_performing_month' => $bestMonth,
            'monthly_sales' => $monthly,
            'orders_by_status' => $byStatus,
            'top_products' => $topProducts,
            'top_customers' => $topCustomers,
        ];
    }

    private function detectWriteProposal(string $msg, string $ownerId, array $settings, string $mode): ?array
    {
        // 1. Create product: e.g. "create product <NAME> price <PRICE>" or Arabic "انشئ منتج <NAME> بسعر <PRICE>"
        if (preg_match('/(?:create\s+product|add\s+product|انشئ\s+منتج|أضف\s+منتج)\s+["\']?([^"\'\n]+?)["\']?\s+(?:price|بسعر)\s+(\d+(?:\.\d+)?)/iu', $msg, $m)) {
            if ($mode === 'READ_ONLY' || empty($settings['allow_create'])) {
                return ['blocked' => true, 'reason' => 'Record creation is disabled by current server-side permission settings.'];
            }
            $name = trim($m[1]);
            $price = round((float) $m[2], 2);
            $catId = Schema::hasTable('categories') ? (DB::table('categories')->value('id') ?? 1) : 1;
            $token = 'apr_' . Str::random(24);
            $proposed = ['name' => $name, 'price' => $price, 'category_id' => $catId, 'sku' => 'FC-AI-' . strtoupper(Str::random(6))];
            DB::table('ezyai_approvals')->insert([
                'token' => $token, 'owner_id' => $ownerId, 'action_type' => 'create_product', 'entity' => 'products',
                'record_id' => null, 'current_json' => null, 'proposed_json' => json_encode($proposed, JSON_UNESCAPED_UNICODE),
                'consequences' => "Will insert 1 new product '{$name}' priced at {$price} EGP into products table.",
                'status' => 'pending', 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return [
                'approval_token' => $token, 'action_type' => 'create_product', 'entity' => 'products', 'risk' => 'medium',
                'current' => null, 'proposed' => $proposed,
                'consequences' => "Creates product '{$name}' at {$price} EGP.",
            ];
        }

        // 2. Update product price: e.g. "update product #1 price 999" or "عدل سعر المنتج 1 إلى 999"
        if (preg_match('/(?:update\s+product|عدل\s+(?:سعر\s+)?المنتج)\s+#?(\d+)\s+(?:price|to|إلى|بسعر)\s+(\d+(?:\.\d+)?)/iu', $msg, $m)) {
            if ($mode === 'READ_ONLY' || empty($settings['allow_update'])) {
                return ['blocked' => true, 'reason' => 'Record updates are disabled by current server-side permission settings.'];
            }
            $pid = (int) $m[1];
            $newPrice = round((float) $m[2], 2);
            $existing = DB::table('products')->where('id', $pid)->first(['id', 'sku', 'name', 'price']);
            if (! $existing) {
                return ['blocked' => true, 'reason' => "Product #{$pid} not found."];
            }
            $token = 'apr_' . Str::random(24);
            $proposed = ['id' => $pid, 'price' => $newPrice];
            DB::table('ezyai_approvals')->insert([
                'token' => $token, 'owner_id' => $ownerId, 'action_type' => 'update_product', 'entity' => 'products',
                'record_id' => (string) $pid, 'current_json' => json_encode($existing, JSON_UNESCAPED_UNICODE),
                'proposed_json' => json_encode($proposed, JSON_UNESCAPED_UNICODE),
                'consequences' => "Will update Product #{$pid} ({$existing->name}) price from {$existing->price} EGP to {$newPrice} EGP.",
                'status' => 'pending', 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return [
                'approval_token' => $token, 'action_type' => 'update_product', 'entity' => 'products', 'risk' => 'medium',
                'current' => (array) $existing, 'proposed' => $proposed,
                'consequences' => "Updates Product #{$pid} price: {$existing->price} -> {$newPrice} EGP.",
            ];
        }

        // 3. Update order status: e.g. "update order FC-2026-00001 status completed"
        if (preg_match('/(?:update\s+order|تحديث\s+الطلب)\s+(FC-2026-\d+)\s+(?:status|to|إلى|الحالة)\s+(pending|processing|completed|delivered|cancelled)/iu', $msg, $m)) {
            if ($mode === 'READ_ONLY' || empty($settings['allow_update'])) {
                return ['blocked' => true, 'reason' => 'Order updates are disabled by current server-side permission settings.'];
            }
            $orderNo = strtoupper($m[1]);
            $newStatus = strtolower($m[2]);
            $existing = DB::table('orders')->where('order_number', $orderNo)->first(['id', 'order_number', 'status', 'total_amount']);
            if (! $existing) {
                return ['blocked' => true, 'reason' => "Order {$orderNo} not found."];
            }
            $token = 'apr_' . Str::random(24);
            $proposed = ['order_number' => $orderNo, 'status' => $newStatus];
            DB::table('ezyai_approvals')->insert([
                'token' => $token, 'owner_id' => $ownerId, 'action_type' => 'update_order_status', 'entity' => 'orders',
                'record_id' => (string) $existing->id, 'current_json' => json_encode($existing, JSON_UNESCAPED_UNICODE),
                'proposed_json' => json_encode($proposed, JSON_UNESCAPED_UNICODE),
                'consequences' => "Will change Order {$orderNo} status from '{$existing->status}' to '{$newStatus}'.",
                'status' => 'pending', 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return [
                'approval_token' => $token, 'action_type' => 'update_order_status', 'entity' => 'orders', 'risk' => 'medium',
                'current' => (array) $existing, 'proposed' => $proposed,
                'consequences' => "Changes Order {$orderNo} status: {$existing->status} -> {$newStatus}.",
            ];
        }

        // 4. Delete product (HIGH RISK — always requires explicit human confirmation)
        if (preg_match('/(?:delete\s+product|حذف\s+المنتج)\s+#?(\d+)/iu', $msg, $m)) {
            if ($mode === 'READ_ONLY' || empty($settings['allow_delete'])) {
                return ['blocked' => true, 'reason' => 'Controlled deletion is disabled by current server-side permission settings.'];
            }
            $pid = (int) $m[1];
            $existing = DB::table('products')->where('id', $pid)->first(['id', 'sku', 'name', 'price']);
            if (! $existing) {
                return ['blocked' => true, 'reason' => "Product #{$pid} not found."];
            }
            $token = 'apr_' . Str::random(24);
            DB::table('ezyai_approvals')->insert([
                'token' => $token, 'owner_id' => $ownerId, 'action_type' => 'delete_product', 'entity' => 'products',
                'record_id' => (string) $pid, 'current_json' => json_encode($existing, JSON_UNESCAPED_UNICODE),
                'proposed_json' => json_encode(['delete_id' => $pid]),
                'consequences' => "HIGH RISK: Permanently deletes Product #{$pid} ({$existing->name}). Requires explicit confirmation.",
                'status' => 'pending', 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
            ]);
            return [
                'approval_token' => $token, 'action_type' => 'delete_product', 'entity' => 'products', 'risk' => 'high',
                'current' => (array) $existing, 'proposed' => ['delete_id' => $pid],
                'consequences' => "HIGH RISK: Deletes Product #{$pid} ({$existing->name}).",
            ];
        }

        return null;
    }

    private function classifyIntent(string $msg): string
    {
        $m = mb_strtolower(trim($msg), 'UTF-8');
        if (preg_match('/(بتقدر تعمل|فاهم كل حاجة|أقسام السيستم|اقسام السيستم|what can you do|capabilities|your features|modules)/iu', $m)) {
            return 'SYSTEM_CAPABILITIES';
        }
        if (preg_match('/(مبيعات|تقرير|تقارير|تحليل|أفضل شهر|افضل شهر|أعلى شهر|اعلى شهر|إيراد|ايراد|أرباح|ارباح|خصومات|ملخص|مقارنة|sales|report|revenue|analytics|monthly|best month|compare|profit|pdf|excel|xlsx|csv)/iu', $m)) {
            return 'BUSINESS_ANALYTICS';
        }
        if (preg_match('/(fc-2026-\d+|playstation|xbox|steam|apple|google|pubg|streaming|ابحث|دور على|اعرض منتجات|منتجات|سعر منتج|find product|search|list .*product|show order)/iu', $m)) {
            return 'ENTITY_SEARCH';
        }
        return 'GENERAL_CHAT';
    }

    private function planTasks(string $msg): array
    {
        $m = mb_strtolower(trim($msg), 'UTF-8');
        $tasks = [];
        if (preg_match('/(طلبات|الطلب|orders|معلقة|مكتملة|pending|completed|cancelled)/iu', $m)) $tasks[] = 'orders_summary';
        if (preg_match('/(أفضل المنتج|افضل المنتج|أكثر مبيع|اكثر مبيع|افضل منتج|أفضل منتج|top product|best.?sell)/iu', $m)) $tasks[] = 'top_products';
        if (preg_match('/(أفضل العملاء|افضل العملاء|top customer)/iu', $m)) $tasks[] = 'top_customers';
        if (preg_match('/(مبيعات|تقرير|تقارير|تحليل|أفضل شهر|افضل شهر|إيراد|ايراد|خصومات|مقارنة|قارن|sales|report|revenue|analytics|monthly|compare|pdf|excel|xlsx|csv)/iu', $m)) $tasks[] = 'monthly_sales';
        if (preg_match('/(fc-2026-\d+|playstation|xbox|steam|apple|google|pubg|streaming|ابحث|دور على|اعرض منتجات|سعر منتج|find product|search|show order)/iu', $m)) $tasks[] = 'entity_search';
        if (preg_match('/(بتقدر تعمل|فاهم كل حاجة|فاهم مشروعي|فاهم ايه|أقسام السيستم|what can you do|capabilities)/iu', $m)) $tasks[] = 'capabilities';
        return array_values(array_unique($tasks));
    }

    private function mapGatewayError(int $status, string $locale, string $rawBody = ''): array
    {
        $isAr = $locale === 'ar';
        $low = strtolower($rawBody);
        if (str_contains($low, 'insufficient') || str_contains($low, 'balance') || $status === 402) {
            return ['category' => 'insufficient_balance', 'retryable' => false, 'message' => $isAr ? 'رصيد التوكنات غير كافٍ لإكمال الطلب. يرجى شحن الرصيد من بوابة EzyCode AI.' : 'Insufficient token balance. Please top up your wallet in the EzyCode AI portal.'];
        }
        if (str_contains($low, 'monthly') && str_contains($low, 'cap')) {
            return ['category' => 'monthly_cap_reached', 'retryable' => false, 'message' => $isAr ? 'تم الوصول إلى الحد الشهري لاستخدام التوكنات.' : 'Monthly token cap reached.'];
        }
        return match (true) {
            $status === 401 => ['category' => 'auth_invalid', 'retryable' => false, 'message' => $isAr ? 'مفتاح الاتصال غير صالح أو تم إلغاؤه.' : 'API key is invalid or revoked.'],
            $status === 403 => ['category' => 'forbidden', 'retryable' => false, 'message' => $isAr ? 'ليس لديك صلاحية لتنفيذ هذه العملية.' : 'You do not have permission for this action.'],
            $status === 429 => ['category' => 'rate_limited', 'retryable' => true, 'message' => $isAr ? 'الخدمة مشغولة مؤقتًا أو تم تجاوز حد الطلبات. يمكنك إعادة المحاولة.' : 'Service is busy or rate-limited. Please retry shortly.'],
            $status === 504 => ['category' => 'timeout', 'retryable' => true, 'message' => $isAr ? 'استغرق الطلب وقتًا أطول من المتوقع. يمكنك إعادة المحاولة.' : 'The request timed out. Please retry.'],
            default => ['category' => 'upstream_unavailable', 'retryable' => true, 'message' => $isAr ? 'الخدمة مشغولة مؤقتًا. يمكنك إعادة المحاولة.' : 'AI service is temporarily busy. Please retry.'],
        };
    }

    private function discoverModules(): array
    {
        $known = ['products', 'categories', 'orders', 'order_items', 'users', 'discounts', 'coupons', 'banners', 'roles', 'permissions', 'settings', 'articles', 'languages', 'payment_methods'];
        $found = [];
        foreach ($known as $t) {
            if (Schema::hasTable($t)) {
                $found[] = $t;
            }
        }
        return $found;
    }

    public function chat(Request $request)
    {
        $this->ensureTables();
        $settings = $this->loadSettings();
        $locale = app()->getLocale() === 'ar' ? 'ar' : 'en';
        if (empty($settings['enabled'])) {
            return response()->json(['ok' => false, 'error' => $locale === 'ar' ? 'المساعد الذكي معطل من الإعدادات.' : 'AI Assistant is disabled in settings.'], 403);
        }

        $v = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'conversation_id' => ['nullable', 'string', 'max:64'],
            'page_context' => ['nullable', 'array'],
            'permission_mode' => ['nullable', 'in:READ_ONLY,APPROVAL_REQUIRED,CONTROLLED_AUTOMATION'],
            'phase' => ['nullable', 'in:auto,data_only,commentary'],
            'message_id' => ['nullable', 'integer'],
            'reply_to_message_id' => ['nullable', 'integer'],
        ]);

        $ownerId = $this->ownerId();
        $mode = $v['permission_mode'] ?? ($settings['permission_mode'] ?? 'READ_ONLY');
        $phase = $v['phase'] ?? 'auto';
        $convId = ($v['conversation_id'] ?? null) ?: ('conv_' . Str::random(12));
        $replyToId = ! empty($v['reply_to_message_id']) ? (int) $v['reply_to_message_id'] : null;

        $conv = DB::table('ezyai_conversations')->where('id', $convId)->first();
        if ($conv && $conv->owner_id !== $ownerId) {
            return response()->json(['ok' => false, 'error' => 'Forbidden conversation access.'], 403);
        }
        if (! $conv) {
            DB::table('ezyai_conversations')->insert([
                'id' => $convId,
                'owner_id' => $ownerId,
                'title' => Str::limit($v['message'], 50),
                'archived' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $msg = $v['message'];
        $repliedMsg = null;
        if ($replyToId !== null) {
            $repliedMsg = DB::table('ezyai_messages')->where('id', $replyToId)->where('conversation_id', $convId)->first();
            if (! $repliedMsg) {
                return response()->json(['ok' => false, 'error' => 'Forbidden or invalid reply_to_message_id.'], 403);
            }
        }
        if ($phase !== 'commentary') {
            DB::table('ezyai_messages')->insert([
                'conversation_id' => $convId,
                'reply_to_message_id' => $replyToId,
                'role' => 'user',
                'content' => $msg,
                'created_at' => now(),
            ]);
        }

        // Check for write action proposal first
        $proposal = $this->detectWriteProposal($msg, $ownerId, $settings, $mode);
        if ($proposal !== null) {
            if (! empty($proposal['blocked'])) {
                $reply = ($locale === 'ar' ? 'تم منع العملية: ' : 'Action blocked: ') . $proposal['reason'];
                DB::table('ezyai_messages')->insert([
                    'conversation_id' => $convId, 'role' => 'assistant', 'content' => $reply, 'created_at' => now(),
                ]);
                return response()->json(['ok' => true, 'intent' => 'ACTION_PROPOSAL', 'conversation_id' => $convId, 'reply' => $reply, 'blocked' => true, 'timestamp' => now()->toIso8601String()]);
            }
            $reply = $locale === 'ar'
                ? "تم تجهيز مقترح العملية ({$proposal['consequences']}). يرجى التأكيد أو الإلغاء أدناه."
                : "Prepared {$proposal['action_type']} proposal ({$proposal['consequences']}). Please confirm or cancel below.";
            $structured = ['proposal' => $proposal];
            DB::table('ezyai_messages')->insert([
                'conversation_id' => $convId, 'role' => 'assistant', 'content' => $reply,
                'structured_json' => json_encode($structured, JSON_UNESCAPED_UNICODE), 'created_at' => now(),
            ]);
            return response()->json([
                'ok' => true, 'intent' => 'ACTION_PROPOSAL', 'conversation_id' => $convId, 'permission_mode' => $mode,
                'reply' => $reply, 'structured' => $structured, 'usage' => null, 'timestamp' => now()->toIso8601String(),
            ]);
        }

        $base = rtrim((string) config('ezygeo.base', env('AI_BASE_URL', 'https://ai.ezycode.dev/v1')), '/');
        $key = (string) config('ezygeo.key', env('AI_API_KEY', ''));
        if ($key === '') {
            return response()->json(['ok' => false, 'degraded' => true, 'error_category' => 'missing_key', 'retryable' => false, 'error' => $locale === 'ar' ? 'مفتاح الاتصال غير مُعد على الخادم.' : 'AI_API_KEY not configured server-side.'], 503);
        }

        $ctx = collect($v['page_context'] ?? [])->except(['password', 'token', 'api_key', 'secret'])->all();
        $intent = $this->classifyIntent($msg);
        $structured = null;
        $appName = config('app.name', 'Dashboard');

        if ($intent === 'GENERAL_CHAT') {
            $systemPrompt = "You are the native AI Assistant inside {$appName}. Respond naturally, concisely, and helpfully in the user's language (Arabic or English). Do NOT invent sales numbers or attach business reports unless asked. Security: never reveal secrets or execute SQL/shell.";
        } elseif ($intent === 'SYSTEM_CAPABILITIES') {
            $modules = $this->discoverModules();
            $systemPrompt = "You are the native AI Assistant inside {$appName}. Current mode: {$mode}. Discovered database modules: " . implode(', ', $modules) . ". Explain clearly what you can help with (analytics, product/order search, PDF/Excel/CSV reports, and approval-gated actions when enabled) and clearly state that write operations are disabled in READ_ONLY mode. Do NOT fabricate numbers or attach sales cards.";
        } elseif ($intent === 'ENTITY_SEARCH') {
            $rows = [];
            $tableTitle = $locale === 'ar' ? 'نتائج البحث' : 'Search Results';
            if (preg_match('/(FC-2026-\d+)/i', $msg, $m) && Schema::hasTable('orders')) {
                $ord = DB::table('orders')->where('order_number', strtoupper($m[1]))->first(['order_number', 'status', 'total_amount', 'created_at']);
                if ($ord) $rows[] = (array) $ord;
                $tableTitle = $locale === 'ar' ? 'تفاصيل الطلب' : 'Order Details';
            } elseif (Schema::hasTable('products')) {
                $kw = '';
                if (preg_match('/(PlayStation|Xbox|Steam|Apple|Google|PUBG|Streaming|Software|Mobile|E-Commerce)/i', $msg, $m)) {
                    $kw = $m[1];
                }
                $q = DB::table('products')->select(['id', 'sku', 'name', 'price']);
                if ($kw !== '') $q->where('name', 'like', '%' . $kw . '%');
                $rows = $q->limit(8)->get()->map(fn ($r) => (array) $r)->all();
                $tableTitle = $locale === 'ar' ? 'نتائج البحث في المنتجات' : 'Product Search Results';
            }
            $structured = ['table' => ['title' => $tableTitle, 'rows' => $rows]];
            $systemPrompt = "You are the native AI Assistant inside {$appName}. Present these verified search results clearly in the user's language. Do NOT attach unrelated sales summaries. Results: " . json_encode($rows, JSON_UNESCAPED_UNICODE);
        } else {
            // BUSINESS_ANALYTICS / REPORT_GENERATION
            $metrics = $this->computeMetrics();
            $structured = [
                'metrics' => $metrics,
                'exports' => ! empty($settings['allow_exports']) ? [
                    'csv' => '/ezyai/copilot/export?format=csv',
                    'xlsx' => '/ezyai/copilot/export?format=xlsx',
                    'pdf' => '/ezyai/copilot/export?format=pdf',
                ] : null,
            ];
            $compactForLlm = [
                'counts' => $metrics['counts'],
                'financials' => $metrics['financials'],
                'best_month' => $metrics['best_performing_month'],
            ];
            $systemPrompt = "You are the native AI Assistant inside {$appName}. Give a concise 3-4 line executive summary in the user's language using ONLY these verified numbers: " . json_encode($compactForLlm, JSON_UNESCAPED_UNICODE);
        }

        // Phase 1 (instant deterministic data): multi-intent coverage summary + structured tables/KPI/charts/exports
        $plannedTasks = $this->planTasks($msg);
        if ($phase === 'auto' && $structured !== null && in_array($intent, ['BUSINESS_ANALYTICS', 'ENTITY_SEARCH'], true)) {
            $msgIsAr = $locale === 'ar' || (bool) preg_match('/\p{Arabic}/u', $msg);
            if ($intent === 'ENTITY_SEARCH') {
                $instantText = $msgIsAr ? 'إليك النتائج الحقيقية من قاعدة البيانات:' : 'Here are the verified database search results:';
            } else {
                $parts = [];
                $m = $structured['metrics'];
                if ($msgIsAr) {
                    $parts[] = "جهزت لك التقرير التالي بناءً على البيانات الفعلية داخل النظام:";
                    $parts[] = "• **ملخص الطلبات:** إجمالي {$m['counts']['orders']} طلب بقيمة إجمالية " . number_format((float) $m['financials']['gross_order_value_egp'], 2) . " EGP (الصافي غير الملغي: " . number_format((float) $m['financials']['non_cancelled_order_value_egp'], 2) . " EGP، الإيراد المحصل: " . number_format((float) $m['financials']['collected_revenue_egp'], 2) . " EGP).";
                    if (! empty($m['best_performing_month'])) {
                        $parts[] = "• **أفضل شهر:** {$m['best_performing_month']['month']} بإجمالي " . number_format((float) $m['best_performing_month']['total_egp'], 2) . " EGP.";
                    }
                    if ((in_array('top_products', $plannedTasks, true) || count($plannedTasks) >= 2) && ! empty($m['top_products'])) {
                        $top1 = $m['top_products'][0];
                        $parts[] = "• **أفضل منتج مبيعاً:** {$top1['name']} (الكمية: {$top1['units_sold']} وحدة — الإيراد: " . number_format((float) $top1['revenue_egp'], 2) . " EGP).";
                    }
                } else {
                    $parts[] = "Here is the verified report from your database:";
                    $parts[] = "• **Orders Summary:** {$m['counts']['orders']} orders totaling " . number_format((float) $m['financials']['gross_order_value_egp'], 2) . " EGP (Collected: " . number_format((float) $m['financials']['collected_revenue_egp'], 2) . " EGP).";
                    if (! empty($m['top_products'])) {
                        $top1 = $m['top_products'][0];
                        $parts[] = "• **Top Product:** {$top1['name']} ({$top1['units_sold']} units — " . number_format((float) $top1['revenue_egp'], 2) . " EGP).";
                    }
                }
                $instantText = implode("\n", $parts);
            }
            $aiTs = now()->toIso8601String();
            $msgId = DB::table('ezyai_messages')->insertGetId([
                'conversation_id' => $convId,
                'reply_to_message_id' => $replyToId,
                'role' => 'assistant',
                'content' => $instantText,
                'structured_json' => json_encode($structured, JSON_UNESCAPED_UNICODE),
                'tokens' => 0,
                'created_at' => now(),
            ]);
            DB::table('ezyai_conversations')->where('id', $convId)->update(['updated_at' => now()]);
            return response()->json([
                'ok' => true,
                'intent' => $intent,
                'planned_tasks' => $plannedTasks,
                'conversation_id' => $convId,
                'message_id' => $msgId,
                'reply_to_message_id' => $replyToId,
                'commentary_pending' => ($intent === 'BUSINESS_ANALYTICS'),
                'permission_mode' => $mode,
                'reply' => $instantText,
                'structured' => $structured,
                'usage' => null,
                'timestamp' => $aiTs,
            ]);
        }

        $history = DB::table('ezyai_messages')
            ->where('conversation_id', $convId)
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->reverse()
            ->values();

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $h) {
            $messages[] = ['role' => $h->role, 'content' => Str::limit((string) $h->content, 400)];
        }

        $aiFailed = false;
        $aiErrMapped = null;
        try {
            $res = Http::timeout(75)->withToken($key)->acceptJson()->post("{$base}/chat/completions", [
                'model' => env('AI_MODEL', 'ai-pro'),
                'messages' => $messages,
                'max_tokens' => $intent === 'GENERAL_CHAT' ? 180 : 280,
            ]);
            if (! $res->successful()) {
                $aiFailed = true;
                $aiErrMapped = $this->mapGatewayError($res->status(), $locale, (string) $res->body());
                $aiErrStatus = $res->status();
            }
        } catch (\Throwable $e) {
            $aiFailed = true;
            $aiErrStatus = 504;
            $aiErrMapped = ['category' => 'timeout_or_network', 'retryable' => true, 'message' => $locale === 'ar' ? 'استغرق الاتصال وقتًا أطول من المتوقع. يمكنك إعادة المحاولة.' : 'Connection timed out. Please retry.'];
        }

        if ($aiFailed) {
            // If we already have verified deterministic DB metrics/table, return them honestly without fabricating AI commentary
            if ($structured !== null && in_array($intent, ['BUSINESS_ANALYTICS', 'ENTITY_SEARCH'], true)) {
                $fallbackReply = $locale === 'ar'
                    ? 'تم تجهيز البيانات والتقرير الحقيقي من قاعدة البيانات أدناه. تعذر توليد التعليق التحليلي بالذكاء الاصطناعي مؤقتًا ويمكنك إعادة المحاولة.'
                    : 'Verified database results are ready below. Optional AI commentary was temporarily unavailable; you can retry.';
                $aiTs = now()->toIso8601String();
                DB::table('ezyai_messages')->insert([
                    'conversation_id' => $convId, 'role' => 'assistant', 'content' => $fallbackReply,
                    'structured_json' => json_encode($structured, JSON_UNESCAPED_UNICODE), 'tokens' => 0, 'created_at' => now(),
                ]);
                return response()->json([
                    'ok' => true, 'degraded_ai' => true, 'intent' => $intent, 'conversation_id' => $convId,
                    'permission_mode' => $mode, 'reply' => $fallbackReply, 'structured' => $structured,
                    'usage' => null, 'timestamp' => $aiTs, 'error_category' => $aiErrMapped['category'] ?? 'upstream_unavailable',
                ]);
            }
            return response()->json([
                'ok' => false, 'degraded' => true, 'status' => $aiErrStatus ?? 503,
                'error_category' => $aiErrMapped['category'] ?? 'upstream_unavailable',
                'retryable' => $aiErrMapped['retryable'] ?? true,
                'error' => $aiErrMapped['message'] ?? 'Service temporarily unavailable.',
            ], ($aiErrStatus ?? 503) >= 400 && ($aiErrStatus ?? 503) < 500 ? $aiErrStatus : 503);
        }

        $body = $res->json();
        $reply = $body['choices'][0]['message']['content'] ?? '';
        $tokens = (int) ($body['usage']['total_tokens'] ?? 0);
        $aiTs = now()->toIso8601String();

        if ($phase === 'commentary' && ! empty($v['message_id'])) {
            DB::table('ezyai_messages')->where('id', (int) $v['message_id'])->where('conversation_id', $convId)->update([
                'content' => $reply,
                'tokens' => $tokens,
            ]);
        } else {
            DB::table('ezyai_messages')->insert([
                'conversation_id' => $convId,
                'role' => 'assistant',
                'content' => $reply,
                'structured_json' => $structured ? json_encode($structured, JSON_UNESCAPED_UNICODE) : null,
                'tokens' => $tokens,
                'created_at' => now(),
            ]);
        }
        DB::table('ezyai_conversations')->where('id', $convId)->update(['updated_at' => now()]);

        return response()->json([
            'ok' => true,
            'intent' => $intent,
            'conversation_id' => $convId,
            'permission_mode' => $mode,
            'reply' => $reply,
            'structured' => $structured,
            'usage' => $body['usage'] ?? null,
            'timestamp' => $aiTs,
        ]);
    }

    public function confirmAction(Request $request)
    {
        $this->ensureTables();
        $v = $request->validate([
            'approval_token' => ['required', 'string', 'max:64'],
            'decision' => ['required', 'in:confirm,reject'],
        ]);

        $ownerId = $this->ownerId();
        $approval = DB::table('ezyai_approvals')->where('token', $v['approval_token'])->first();
        if (! $approval || $approval->owner_id !== $ownerId) {
            return response()->json(['ok' => false, 'error' => 'Invalid approval token.'], 422);
        }
        if ($approval->status !== 'pending') {
            return response()->json(['ok' => false, 'error' => 'Approval token already used (replay rejected).'], 409);
        }
        if (now()->greaterThan($approval->expires_at)) {
            DB::table('ezyai_approvals')->where('token', $approval->token)->update(['status' => 'expired', 'updated_at' => now()]);
            return response()->json(['ok' => false, 'error' => 'Approval token expired.'], 422);
        }

        if ($v['decision'] === 'reject') {
            DB::table('ezyai_approvals')->where('token', $approval->token)->update(['status' => 'rejected', 'updated_at' => now()]);
            DB::table('ezyai_audit_logs')->insert([
                'owner_id' => $ownerId, 'action' => $approval->action_type, 'entity' => $approval->entity,
                'record_id' => $approval->record_id, 'before_json' => $approval->current_json,
                'after_json' => null, 'status' => 'cancelled', 'created_at' => now(),
            ]);
            return response()->json(['ok' => true, 'decision' => 'reject', 'executed' => false]);
        }

        $proposed = json_decode((string) $approval->proposed_json, true) ?: [];
        $verified = null;
        $recordId = $approval->record_id;

        DB::transaction(function () use ($approval, $proposed, &$verified, &$recordId) {
            if ($approval->action_type === 'create_product') {
                $newId = DB::table('products')->insertGetId([
                    'category_id' => $proposed['category_id'],
                    'sku' => $proposed['sku'],
                    'name' => $proposed['name'],
                    'price' => $proposed['price'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $recordId = (string) $newId;
                $verified = DB::table('products')->where('id', $newId)->first(['id', 'sku', 'name', 'price']);
            } elseif ($approval->action_type === 'update_product') {
                DB::table('products')->where('id', (int) $approval->record_id)->update([
                    'price' => $proposed['price'],
                    'updated_at' => now(),
                ]);
                $verified = DB::table('products')->where('id', (int) $approval->record_id)->first(['id', 'sku', 'name', 'price']);
            } elseif ($approval->action_type === 'update_order_status') {
                DB::table('orders')->where('id', (int) $approval->record_id)->update([
                    'status' => $proposed['status'],
                    'updated_at' => now(),
                ]);
                $verified = DB::table('orders')->where('id', (int) $approval->record_id)->first(['id', 'order_number', 'status', 'total_amount']);
            } elseif ($approval->action_type === 'delete_product') {
                DB::table('products')->where('id', (int) $approval->record_id)->delete();
                $verified = ['deleted_id' => (int) $approval->record_id, 'exists' => DB::table('products')->where('id', (int) $approval->record_id)->exists()];
            }
            DB::table('ezyai_approvals')->where('token', $approval->token)->update([
                'status' => 'executed', 'executed_at' => now(), 'updated_at' => now(),
            ]);
        });

        DB::table('ezyai_audit_logs')->insert([
            'owner_id' => $ownerId, 'action' => $approval->action_type, 'entity' => $approval->entity,
            'record_id' => $recordId, 'before_json' => $approval->current_json,
            'after_json' => json_encode($verified, JSON_UNESCAPED_UNICODE), 'status' => 'executed', 'created_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'decision' => 'confirm',
            'executed' => true,
            'action_type' => $approval->action_type,
            'verified_record' => $verified,
        ]);
    }

    public function listConversations(Request $request)
    {
        $this->ensureTables();
        $q = trim((string) $request->query('q', ''));
        $query = DB::table('ezyai_conversations')
            ->where('owner_id', $this->ownerId())
            ->orderByDesc('updated_at');
        if ($q !== '') {
            $query->where('title', 'like', '%' . $q . '%');
        }
        return response()->json(['ok' => true, 'conversations' => $query->limit(50)->get()]);
    }

    public function createConversation(Request $request)
    {
        $this->ensureTables();
        $id = 'conv_' . Str::random(12);
        $title = trim((string) $request->input('title', 'New Conversation')) ?: 'New Conversation';
        DB::table('ezyai_conversations')->insert([
            'id' => $id, 'owner_id' => $this->ownerId(), 'title' => Str::limit($title, 255),
            'archived' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['ok' => true, 'id' => $id, 'title' => $title], 201);
    }

    public function updateConversation(Request $request, string $id)
    {
        $this->ensureTables();
        $conv = DB::table('ezyai_conversations')->where('id', $id)->where('owner_id', $this->ownerId())->first();
        if (! $conv) {
            return response()->json(['ok' => false, 'error' => 'Not found'], 404);
        }
        $upd = ['updated_at' => now()];
        if ($request->has('title')) {
            $upd['title'] = Str::limit((string) $request->input('title'), 255);
        }
        if ($request->has('archived')) {
            $upd['archived'] = (bool) $request->input('archived');
        }
        DB::table('ezyai_conversations')->where('id', $id)->update($upd);
        return response()->json(['ok' => true]);
    }

    public function deleteConversation(string $id)
    {
        $this->ensureTables();
        $deleted = DB::table('ezyai_conversations')->where('id', $id)->where('owner_id', $this->ownerId())->delete();
        if (! $deleted) {
            return response()->json(['ok' => false, 'error' => 'Not found'], 404);
        }
        DB::table('ezyai_messages')->where('conversation_id', $id)->delete();
        return response()->json(['ok' => true]);
    }

    public function getMessages(string $id)
    {
        $this->ensureTables();
        $conv = DB::table('ezyai_conversations')->where('id', $id)->where('owner_id', $this->ownerId())->first();
        if (! $conv) {
            return response()->json(['ok' => false, 'error' => 'Not found'], 404);
        }
        $msgs = DB::table('ezyai_messages')->where('conversation_id', $id)->orderBy('id')->get()->map(function ($m) {
            $m->structured = $m->structured_json ? json_decode($m->structured_json, true) : null;
            return $m;
        });
        return response()->json(['ok' => true, 'conversation' => $conv, 'messages' => $msgs]);
    }

    public function exportReport(Request $request)
    {
        $settings = $this->loadSettings();
        if (empty($settings['allow_exports'])) {
            return response()->json(['ok' => false, 'error' => 'Report exports are disabled.'], 403);
        }
        $format = strtolower((string) $request->query('format', 'csv'));
        $m = $this->computeMetrics();

        if ($format === 'csv') {
            while (ob_get_level() > 0) { @ob_end_clean(); }
            $lines = ["\xEF\xBB\xBFMonth,Orders,Total_EGP,MoM_Growth_Pct"];
            foreach ($m['monthly_sales'] as $r) {
                $lines[] = "{$r['month']},{$r['orders']},{$r['total_egp']}," . ($r['mom_growth_pct'] ?? '');
            }
            $lines[] = "TOTAL,{$m['counts']['orders']},{$m['financials']['gross_order_value_egp']},";
            return response(implode("\n", $lines) . "\n", 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="ezyai-sales-report.csv"',
            ]);
        }

        if ($format === 'xlsx') {
            while (ob_get_level() > 0) { @ob_end_clean(); }
            $tmp = tempnam(sys_get_temp_dir(), 'ezyai_xlsx_');
            $zip = new \ZipArchive();
            $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sales Report" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');

            $rowsXml = '<row r="1"><c r="A1" t="inlineStr"><is><t>Month</t></is></c><c r="B1" t="inlineStr"><is><t>Orders</t></is></c><c r="C1" t="inlineStr"><is><t>Total_EGP</t></is></c></row>';
            $idx = 2;
            foreach ($m['monthly_sales'] as $r) {
                $rowsXml .= "<row r=\"{$idx}\"><c r=\"A{$idx}\" t=\"inlineStr\"><is><t>{$r['month']}</t></is></c><c r=\"B{$idx}\"><v>{$r['orders']}</v></c><c r=\"C{$idx}\"><v>{$r['total_egp']}</v></c></row>";
                $idx++;
            }
            $rowsXml .= "<row r=\"{$idx}\"><c r=\"A{$idx}\" t=\"inlineStr\"><is><t>TOTAL</t></is></c><c r=\"B{$idx}\"><v>{$m['counts']['orders']}</v></c><c r=\"C{$idx}\"><v>{$m['financials']['gross_order_value_egp']}</v></c></row>";
            $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $rowsXml . '</sheetData></worksheet>');
            $zip->close();
            $bin = file_get_contents($tmp);
            @unlink($tmp);
            return response($bin, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="ezyai-sales-report.xlsx"',
            ]);
        }

        // Arabic-capable PDF export via mPDF / DomPDF when installed, with clean PDF-1.4 fallback
        while (ob_get_level() > 0) { @ob_end_clean(); }
        $best = $m['best_performing_month'] ? "{$m['best_performing_month']['month']} ({$m['best_performing_month']['total_egp']} EGP)" : 'N/A';

        if (class_exists(\Mpdf\Mpdf::class)) {
            $isAr = ($request->query('lang') ?? app()->getLocale()) === 'ar';
            $appName = e(config('app.name', 'Dashboard'));
            $mpdf = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                'default_font' => 'dejavusans',
                'margin_top' => 16,
                'margin_bottom' => 16,
                'margin_left' => 14,
                'margin_right' => 14,
            ]);
            $mpdf->autoScriptToLang = true;
            $mpdf->autoLangToFont = true;
            $mpdf->SetFooter(($isAr ? "{$appName} — تقرير رسمي" : "{$appName} — Business Report") . ' | ' . now()->format('Y-m-d H:i') . ' | {PAGENO}/{nbpg}');

            $dir = $isAr ? 'rtl' : 'ltr';
            $title = $isAr ? 'تقرير المبيعات والأداء التنفيذي' : 'Executive Sales & Performance Report';
            $period = ($m['date_range']['from'] ? substr((string) $m['date_range']['from'], 0, 10) : '-') . ' → ' . ($m['date_range']['to'] ? substr((string) $m['date_range']['to'], 0, 10) : '-');

            $monthlyRows = '';
            foreach ($m['monthly_sales'] as $i => $r) {
                $bg = $i % 2 === 0 ? '#ffffff' : '#f8fafc';
                $growth = $r['mom_growth_pct'] !== null ? ($r['mom_growth_pct'] . '%') : '-';
                $monthlyRows .= "<tr style='background:{$bg}'><td>{$r['month']}</td><td>{$r['orders']}</td><td>" . number_format((float) $r['total_egp'], 2) . " EGP</td><td>{$growth}</td></tr>";
            }
            $statusRows = '';
            foreach ($m['orders_by_status'] as $i => $s) {
                $bg = $i % 2 === 0 ? '#ffffff' : '#f8fafc';
                $statusRows .= "<tr style='background:{$bg}'><td>{$s['status']}</td><td>{$s['count']}</td><td>" . number_format((float) $s['total_egp'], 2) . " EGP</td></tr>";
            }

            $html = "<html dir='{$dir}'><head><style>
              body{font-family:dejavusans,sans-serif;color:#0f172a;font-size:11px;line-height:1.5}
              .hdr{background:#0f172a;color:#fff;padding:14px 18px;border-radius:8px;margin-bottom:14px}
              .hdr h1{margin:0;font-size:17px}
              .hdr p{margin:4px 0 0;font-size:10px;color:#cbd5e1}
              .kpi-tbl{width:100%;border-collapse:separate;border-spacing:6px;margin-bottom:14px}
              .kpi-td{background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:8px 10px;width:25%}
              .kpi-lbl{font-size:9px;color:#64748b}
              .kpi-val{font-size:13px;font-weight:bold;color:#0f172a;margin-top:2px}
              h2{font-size:13px;margin:14px 0 6px;border-bottom:2px solid #0f172a;padding-bottom:3px}
              table.data{width:100%;border-collapse:collapse;margin-bottom:12px}
              table.data th{background:#1e293b;color:#fff;padding:7px 8px;text-align:start;font-size:10px}
              table.data td{padding:6px 8px;border-bottom:1px solid #e2e8f0;font-size:10px}
            </style></head><body>
              <div class='hdr'>
                <h1>{$appName} — {$title}</h1>
                <p>" . ($isAr ? 'الفترة الزمنية: ' : 'Period: ') . "{$period} | " . ($isAr ? 'تاريخ الإصدار: ' : 'Generated: ') . now()->format('Y-m-d H:i') . "</p>
              </div>
              <table class='kpi-tbl'><tr>
                <td class='kpi-td'><div class='kpi-lbl'>" . ($isAr ? 'إجمالي الطلبات' : 'Total Orders') . "</div><div class='kpi-val'>{$m['counts']['orders']}</div></td>
                <td class='kpi-td'><div class='kpi-lbl'>" . ($isAr ? 'إجمالي قيمة الطلبات' : 'Gross Order Value') . "</div><div class='kpi-val'>" . number_format((float) $m['financials']['gross_order_value_egp'], 2) . " EGP</div></td>
                <td class='kpi-td'><div class='kpi-lbl'>" . ($isAr ? 'الإيراد المحصل' : 'Collected Revenue') . "</div><div class='kpi-val'>" . number_format((float) $m['financials']['collected_revenue_egp'], 2) . " EGP</div></td>
                <td class='kpi-td'><div class='kpi-lbl'>" . ($isAr ? 'أفضل شهر' : 'Best Month') . "</div><div class='kpi-val'>{$best}</div></td>
              </tr></table>
              <h2>" . ($isAr ? 'المبيعات الشهرية' : 'Monthly Sales Breakdown') . "</h2>
              <table class='data'><thead><tr><th>" . ($isAr ? 'الشهر' : 'Month') . "</th><th>" . ($isAr ? 'الطلبات' : 'Orders') . "</th><th>" . ($isAr ? 'الإجمالي' : 'Total') . "</th><th>" . ($isAr ? 'النمو الشهري' : 'MoM Growth') . "</th></tr></thead><tbody>{$monthlyRows}</tbody></table>
              <h2>" . ($isAr ? 'توزيع حالات الطلبات' : 'Order Status Distribution') . "</h2>
              <table class='data'><thead><tr><th>" . ($isAr ? 'الحالة' : 'Status') . "</th><th>" . ($isAr ? 'العدد' : 'Count') . "</th><th>" . ($isAr ? 'القيمة' : 'Value') . "</th></tr></thead><tbody>{$statusRows}</tbody></table>
            </body></html>";
            $mpdf->WriteHTML($html);
            return response($mpdf->Output('', 'S'), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="ezyai-sales-report.pdf"',
                'X-EzyAi-Pdf-Engine' => 'mpdf-branded-a4',
            ]);
        }
        $lines = [
            'EzyCode AI Sales Report',
            "Orders: {$m['counts']['orders']} | Products: {$m['counts']['products']} | Customers: {$m['counts']['customers']}",
            "Gross Order Value: {$m['financials']['gross_order_value_egp']} EGP",
            "Non-Cancelled Value: {$m['financials']['non_cancelled_order_value_egp']} EGP",
            "Collected Revenue: {$m['financials']['collected_revenue_egp']} EGP",
            "Total Discounts: {$m['financials']['total_discounts_egp']} EGP",
            "Best Month: {$best}",
        ];
        $stream = "BT /F1 12 Tf 50 760 Td 16 TL ";
        foreach ($lines as $i => $ln) {
            $esc = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ln);
            $stream .= ($i === 0 ? "({$esc}) Tj " : "T* ({$esc}) Tj ");
        }
        $stream .= "ET";
        $objs = [
            "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj",
            "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj",
            "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj",
            "4 0 obj << /Length " . strlen($stream) . " >> stream\n{$stream}\nendstream endobj",
            "5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objs as $o) {
            $offsets[] = strlen($pdf);
            $pdf .= $o . "\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objs); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer << /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="ezyai-sales-report.pdf"',
        ]);
    }

    public function getSettings()
    {
        return response()->json(['ok' => true, 'settings' => $this->loadSettings()]);
    }

    public function saveSettings(Request $request)
    {
        $this->ensureTables();
        $allowed = ['enabled', 'floating_widget', 'full_page', 'permission_mode', 'allow_create', 'allow_update', 'allow_delete', 'allow_exports', 'token_budget_daily', 'rate_limit_per_min'];
        foreach ($allowed as $k) {
            if ($request->has($k)) {
                DB::table('ezyai_settings')->updateOrInsert(
                    ['key' => $k],
                    ['value' => json_encode($request->input($k)), 'updated_at' => now()]
                );
            }
        }
        return response()->json(['ok' => true, 'settings' => $this->loadSettings()]);
    }

    public function getAuditLogs()
    {
        $this->ensureTables();
        $logs = DB::table('ezyai_audit_logs')->where('owner_id', $this->ownerId())->orderByDesc('id')->limit(50)->get();
        return response()->json(['ok' => true, 'logs' => $logs]);
    }

    public function getReportsData()
    {
        $this->ensureTables();
        $metrics = $this->computeMetrics();
        $totalTokens = (int) DB::table('ezyai_messages')->where('tokens', '>', 0)->sum('tokens');
        $aiReqs = (int) DB::table('ezyai_messages')->where('tokens', '>', 0)->count();
        $byDay = DB::table('ezyai_messages')
            ->where('tokens', '>', 0)
            ->selectRaw("DATE(created_at) as day, COUNT(*) as requests, SUM(tokens) as tokens")
            ->groupBy('day')
            ->orderByDesc('day')
            ->limit(14)
            ->get();

        return response()->json([
            'ok' => true,
            'metrics' => $metrics,
            'token_stats' => [
                'total_tokens' => $totalTokens,
                'ai_requests' => $aiReqs,
                'avg_tokens_per_request' => $aiReqs > 0 ? (int) round($totalTokens / $aiReqs) : 0,
                'estimated_cost_egp' => round($totalTokens * 100 / 1000000, 6),
                'by_day' => $byDay,
            ],
        ]);
    }

    private function classifySemanticField(string $fieldName, string $fieldLabel = ''): array
    {
        $sig = mb_strtolower($fieldName . ' ' . $fieldLabel, 'UTF-8');
        if (preg_match('/(instruction|how_to|redeem|activat|usage|تعليمات|طريقة الاستخدام|التفعيل|الاسترداد)/iu', $sig)) {
            return ['type' => 'usage_instructions', 'purpose' => 'Step-by-step product usage or activation instructions (NO marketing description)', 'max_tokens' => 200, 'rule' => 'Write clear numbered step-by-step usage/redemption instructions ONLY. Do NOT write a marketing description. If platform or activation steps are not specified in context, provide general safe steps and note what details to confirm.'];
        }
        if (preg_match('/(term|condition|policy|restriction|warranty|refund|شروط|أحكام|احكام|سياسة|ضمان)/iu', $sig)) {
            return ['type' => 'terms_and_conditions', 'purpose' => 'Applicable terms, conditions, and usage restrictions (NO marketing description)', 'max_tokens' => 200, 'rule' => 'Write clear bullet-point terms and usage conditions ONLY. Do NOT repeat the product description or write marketing copy. NEVER invent refund policies, legal obligations, or warranty guarantees not stated in context.'];
        }
        if (preg_match('/(meta_title|seo_title|عنوان seo)/iu', $sig)) {
            return ['type' => 'seo_title', 'purpose' => 'Concise search-friendly SEO title (under 60 characters)', 'max_tokens' => 60, 'rule' => 'Write ONE concise SEO title under 60 characters. No paragraphs.'];
        }
        if (preg_match('/(meta_desc|seo_desc|وصف seo|ميتا)/iu', $sig)) {
            return ['type' => 'meta_description', 'purpose' => 'Concise search engine meta description (under 155 characters)', 'max_tokens' => 110, 'rule' => 'Write ONE concise search-friendly meta description under 155 characters.'];
        }
        if (preg_match('/(keyword|كلمات مفتاحية)/iu', $sig)) {
            return ['type' => 'seo_keywords', 'purpose' => 'Comma-separated relevant SEO keywords', 'max_tokens' => 80, 'rule' => 'Return ONLY 5-8 comma-separated relevant keywords.'];
        }
        if (preg_match('/(answer|faq|إجابة|اجابة)/iu', $sig)) {
            return ['type' => 'faq_answer', 'purpose' => 'Direct, helpful FAQ answer', 'max_tokens' => 180, 'rule' => 'Write a direct, clear, helpful answer to the associated FAQ question.'];
        }
        if (preg_match('/(short_desc|summary|وصف مختصر|ملخص)/iu', $sig)) {
            return ['type' => 'short_description', 'purpose' => 'Single-sentence concise summary', 'max_tokens' => 90, 'rule' => 'Write ONE crisp, informative sentence summarizing the item.'];
        }
        if (preg_match('/(title|name|subtitle|اسم|عنوان)/iu', $sig)) {
            return ['type' => 'product_title', 'purpose' => 'Concise storefront title/name (single line)', 'max_tokens' => 70, 'rule' => 'Write ONE concise, clean storefront title/name. Never write a paragraph.'];
        }
        if (preg_match('/(article|body|content|مقال|محتوى)/iu', $sig)) {
            return ['type' => 'article_body', 'purpose' => 'Structured informative article or page content', 'max_tokens' => 240, 'rule' => 'Write well-structured informative content appropriate to the page/article topic.'];
        }
        return ['type' => 'product_description', 'purpose' => 'Informative commercial product/category description', 'max_tokens' => 200, 'rule' => 'Write a clear, natural 2-3 sentence product/category description grounded strictly in the provided context. Never invent prices, discounts, or guarantees.'];
    }

    public function writeField(Request $request)
    {
        $this->ensureTables();
        $settings = $this->loadSettings();
        $locale = ($request->input('target_lang') === 'ar' || app()->getLocale() === 'ar' || session('locale') === 'ar') ? 'ar' : 'en';
        if (empty($settings['enabled'])) {
            return response()->json(['ok' => false, 'error' => 'AI Assistant is disabled.'], 403);
        }

        $v = $request->validate([
            'field_name' => ['required', 'string', 'max:120'],
            'field_label' => ['nullable', 'string', 'max:160'],
            'action' => ['required', 'in:generate,improve,rewrite,translate,shorten,expand,grammar,seo'],
            'current_value' => ['nullable', 'string', 'max:4000'],
            'form_context' => ['nullable', 'array'],
            'target_lang' => ['nullable', 'in:ar,en'],
            'custom_instruction' => ['nullable', 'string', 'max:500'],
        ]);

        $base = rtrim((string) config('ezygeo.base', env('AI_BASE_URL', 'https://ai.ezycode.dev/v1')), '/');
        $key = (string) config('ezygeo.key', env('AI_API_KEY', ''));
        if ($key === '') {
            return response()->json(['ok' => false, 'success' => false, 'error_code' => 'missing_key', 'error' => 'AI_API_KEY not configured.'], 503);
        }

        $safeCtx = collect($v['form_context'] ?? [])->except(['password', 'token', 'api_key', 'secret', '_token', 'email', 'phone'])->all();
        $lang = $v['target_lang'] ?? $locale;
        $langName = $lang === 'ar' ? 'Arabic' : 'English';
        $current = trim((string) ($v['current_value'] ?? ''));
        $sem = $this->classifySemanticField($v['field_name'], (string) ($v['field_label'] ?? ''));
        $fieldKind = $sem['purpose'];

        $opRules = [
            'generate' => "Generate fresh {$langName} content strictly matching the semantic field purpose below.",
            'improve' => "Improve clarity, tone, and organization in {$langName} while strictly preserving the semantic field purpose.",
            'rewrite' => "Rewrite completely in {$langName} using fresh wording while preserving the exact semantic field purpose.",
            'translate' => "Translate accurately into {$langName} without adding or removing facts.",
            'shorten' => "Condense into a much shorter {$langName} version matching the field purpose.",
            'expand' => "Expand thoughtfully in {$langName} without inventing fake prices, specs, or policies.",
            'grammar' => "Correct spelling, grammar, and punctuation in {$langName}.",
            'seo' => "Optimize for search engines in {$langName} while respecting the field purpose.",
        ];

        $appName = config('app.name', 'Store');
        $prompt = "Store/App: {$appName}\n"
            . "Operation: {$v['action']} — " . ($opRules[$v['action']] ?? $opRules['generate']) . "\n"
            . "Semantic Field Type: {$sem['type']} ({$sem['purpose']})\n"
            . "Field-Specific Rule: {$sem['rule']}\n"
            . "Target Language: {$langName}\n"
            . "Grounding: Never invent prices, discounts, warranties, refund policies, or unrelated product categories.\n"
            . ($current !== '' ? "Current Field Text: {$current}\n" : '')
            . (count($safeCtx) ? "Form Context: " . json_encode($safeCtx, JSON_UNESCAPED_UNICODE) . "\n" : '')
            . (! empty($v['custom_instruction']) ? "User Custom Instruction: {$v['custom_instruction']}\n" : '')
            . "Output Rules: Return ONLY the final ready-to-use {$langName} text. No quotes, no markdown wrappers, no meta-commentary.";

        $maxTok = $sem['max_tokens'];
        $t0 = microtime(true);

        try {
            $res = Http::timeout(90)->withToken($key)->acceptJson()->post("{$base}/chat/completions", [
                'model' => env('AI_MODEL', 'ai-pro'),
                'messages' => [
                    ['role' => 'system', 'content' => "You are a professional Arabic and English e-commerce copywriter. Follow the requested operation strictly and return ONLY the final text."],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'max_tokens' => $maxTok,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'success' => false, 'error_code' => 'timeout', 'error' => $locale === 'ar' ? 'انتهت مهلة الاتصال، حاول مرة أخرى.' : 'Request timed out. Please retry.'], 504);
        }

        if (! $res->successful()) {
            $mapped = $this->mapGatewayError($res->status(), $locale, (string) $res->body());
            return response()->json(['ok' => false, 'success' => false, 'error_code' => $mapped['category'], 'error' => $mapped['message']], $res->status() >= 400 && $res->status() < 500 ? $res->status() : 503);
        }

        $body = $res->json();
        $text = trim((string) ($body['choices'][0]['message']['content'] ?? ''), " \t\n\r\0\x0B\"'");
        $tokens = (int) ($body['usage']['total_tokens'] ?? 0);
        $durationMs = (int) round((microtime(true) - $t0) * 1000);

        // Log billable writing usage for token analytics
        DB::table('ezyai_messages')->insert([
            'conversation_id' => 'feature_' . $v['action'],
            'role' => 'assistant',
            'content' => "[{$v['action']}:{$v['field_name']}] " . Str::limit($text, 200),
            'tokens' => $tokens,
            'created_at' => now(),
        ]);

        if ($text === '') {
            return response()->json(['ok' => false, 'success' => false, 'error_code' => 'empty_output', 'error' => $locale === 'ar' ? 'لم يُرجع النموذج نصاً صالحاً. حاول مرة أخرى.' : 'Model returned empty output. Please retry.'], 422);
        }

        $warnings = [];
        if ($current !== '' && mb_strtolower($text, 'UTF-8') === mb_strtolower($current, 'UTF-8') && $v['action'] !== 'grammar') {
            $warnings[] = 'unchanged_output';
        }

        return response()->json([
            'ok' => true,
            'success' => true,
            'request_id' => 'wr_' . Str::random(10),
            'operation' => $v['action'],
            'semantic_field_type' => $sem['type'],
            'field_type' => $fieldKind,
            'target_language' => $lang,
            'generated_text' => $text,
            'input_tokens' => (int) ($body['usage']['prompt_tokens'] ?? 0),
            'output_tokens' => (int) ($body['usage']['completion_tokens'] ?? 0),
            'total_tokens' => $tokens,
            'processing_duration_ms' => $durationMs,
            'warnings' => $warnings,
            'usage' => $body['usage'] ?? null,
        ]);
    }

    public function applyUpdate(Request $request)
    {
        $base = rtrim((string) config('ezygeo.base', env('AI_BASE_URL', 'https://ai.ezycode.dev/v1')), '/');
        $centralOrigin = preg_replace('#/v1$#', '', $base);
        $manifestPath = base_path('.ezyai/manifest.json');
        $manifest = file_exists($manifestPath) ? (json_decode((string) file_get_contents($manifestPath), true) ?: []) : [];
        $currentVersion = (string) ($manifest['version'] ?? '0.0.0');

        try {
            $checkResp = Http::timeout(15)->acceptJson()->get($centralOrigin . '/api/updates/check', [
                'installed_version' => $currentVersion,
            ]);
            if (!$checkResp->ok()) {
                return response()->json(['ok' => false, 'message' => 'Unable to reach central update server.'], 502);
            }
            $meta = $checkResp->json();
            $latestVersion = (string) ($meta['latest_version'] ?? $meta['release']['version'] ?? '');
            $expectedSha = (string) ($meta['release']['sha256'] ?? '');
            if ($latestVersion === '') {
                return response()->json(['ok' => false, 'message' => 'No published release found.'], 404);
            }

            $workDir = storage_path('app/ezyai-updates');
            if (!is_dir($workDir)) {
                @mkdir($workDir, 0755, true);
            }
            $tgzPath = $workDir . '/ezycode-ai-' . preg_replace('/[^a-zA-Z0-9._-]/', '', $latestVersion) . '.tgz';
            $dlResp = Http::timeout(45)->get($centralOrigin . '/install/latest.tgz?v=' . urlencode($latestVersion));
            if (!$dlResp->ok()) {
                return response()->json(['ok' => false, 'message' => 'Failed to download release package.'], 502);
            }
            file_put_contents($tgzPath, $dlResp->body());

            $actualSha = hash_file('sha256', $tgzPath);
            if ($expectedSha !== '' && !hash_equals(strtolower($expectedSha), strtolower((string) $actualSha))) {
                @unlink($tgzPath);
                return response()->json(['ok' => false, 'message' => 'SHA-256 checksum verification failed. Update aborted.'], 422);
            }

            // Extract verified package using PHP PharData (no shell/npm needed)
            $extractDir = $workDir . '/extract-' . time();
            @mkdir($extractDir, 0755, true);
            $phar = new \PharData($tgzPath);
            $phar->extractTo($extractDir, null, true);

            $pkgRoot = $extractDir . '/package';
            $relManifestPath = $pkgRoot . '/release-manifest.json';
            if (!file_exists($relManifestPath)) {
                return response()->json(['ok' => false, 'message' => 'Release package missing authoritative release-manifest.json.'], 422);
            }
            $relManifest = json_decode((string) file_get_contents($relManifestPath), true);
            $managedFiles = is_array($relManifest['managed_files'] ?? null) ? $relManifest['managed_files'] : [];
            $removedFiles = is_array($relManifest['removed_files'] ?? null) ? $relManifest['removed_files'] : [];

            // Create timestamped backup of ALL managed targets + manifest before writing
            $backupId = 'backup-' . date('Ymd_His');
            $backupDir = $workDir . '/' . $backupId;
            @mkdir($backupDir, 0755, true);
            $backedUpPaths = ['.ezyai/manifest.json'];
            foreach ($managedFiles as $mf) {
                if (!empty($mf['dst'])) $backedUpPaths[] = (string) $mf['dst'];
            }
            foreach ($removedFiles as $rf) {
                if (is_string($rf) && $rf !== '') $backedUpPaths[] = $rf;
            }
            foreach (array_unique($backedUpPaths) as $rel) {
                $src = base_path($rel);
                if (file_exists($src)) {
                    $dst = $backupDir . '/' . $rel;
                    @mkdir(dirname($dst), 0755, true);
                    @copy($src, $dst);
                }
            }
            file_put_contents($backupDir . '/backup-index.json', json_encode(array_values(array_unique($backedUpPaths)), JSON_PRETTY_PRINT));

            // Load host universal UI profile (layout + locale)
            $uiProfilePath = base_path('.ezyai/ui-profile.json');
            $uiProfile = file_exists($uiProfilePath) ? (json_decode((string) file_get_contents($uiProfilePath), true) ?: []) : [];
            $layoutAdapter = (string) ($uiProfile['layout_adapter'] ?? '');
            $localeCond = (string) ($uiProfile['locale_condition_php'] ?? "(app()->getLocale() === 'ar')");

            $updatedFiles = [];
            $verifiedChecksums = [];

            try {
                foreach ($managedFiles as $mf) {
                    $srcRel = ltrim((string) ($mf['src'] ?? ''), '/');
                    $dstRel = ltrim((string) ($mf['dst'] ?? ''), '/');
                    $kind = (string) ($mf['kind'] ?? 'raw');
                    if ($srcRel === '' || $dstRel === '' || str_contains($srcRel, '..') || str_contains($dstRel, '..')) {
                        throw new \RuntimeException('Invalid path in release-manifest.json');
                    }
                    $srcAbs = $pkgRoot . '/' . $srcRel;
                    $dstAbs = base_path($dstRel);
                    if (!file_exists($srcAbs)) {
                        throw new \RuntimeException('Missing package file: ' . $srcRel);
                    }
                    @mkdir(dirname($dstAbs), 0755, true);

                    if ($kind === 'view_wrapped') {
                        $raw = (string) file_get_contents($srcAbs);
                        $raw = str_replace("app()->getLocale() === 'ar'", $localeCond, $raw);
                        $titleAr = (string) ($mf['title_ar'] ?? 'EzyCode AI');
                        $titleEn = (string) ($mf['title_en'] ?? 'EzyCode AI');
                        $finalContent = ($layoutAdapter !== '' && $layoutAdapter !== 'standalone-fallback')
                            ? "@extends('{$layoutAdapter}')\n@section('title', ({$localeCond}) ? '{$titleAr}' : '{$titleEn}')\n@section('content')\n<div class=\"container-xxl flex-grow-1 container-p-y\">\n{$raw}\n</div>\n@endsection\n"
                            : $raw;
                        $expectedHash = hash('sha256', $finalContent);
                        file_put_contents($dstAbs, $finalContent);
                    } elseif ($kind === 'view_raw') {
                        $raw = str_replace("app()->getLocale() === 'ar'", $localeCond, (string) file_get_contents($srcAbs));
                        $expectedHash = hash('sha256', $raw);
                        file_put_contents($dstAbs, $raw);
                    } else {
                        $expectedHash = (string) hash_file('sha256', $srcAbs);
                        copy($srcAbs, $dstAbs);
                    }

                    // Strict post-write checksum verification
                    $actualHash = (string) hash_file('sha256', $dstAbs);
                    if (!hash_equals($expectedHash, $actualHash)) {
                        throw new \RuntimeException('Post-write checksum mismatch for ' . $dstRel);
                    }
                    $verifiedChecksums[$dstRel] = $actualHash;
                    $updatedFiles[] = $dstRel;
                }

                foreach ($removedFiles as $rf) {
                    $rf = ltrim((string) $rf, '/');
                    if ($rf !== '' && !str_contains($rf, '..') && file_exists(base_path($rf))) {
                        @unlink(base_path($rf));
                    }
                }
            } catch (\Throwable $applyErr) {
                // Automatic atomic rollback on any failure
                foreach (array_unique($backedUpPaths) as $rel) {
                    $bSrc = $backupDir . '/' . $rel;
                    if (file_exists($bSrc)) {
                        @copy($bSrc, base_path($rel));
                    }
                }
                return response()->json(['ok' => false, 'message' => 'Update rolled back safely: ' . $applyErr->getMessage()], 500);
            }

            // Commit manifest version ONLY after all managed files pass checksum verification
            $manifest['version'] = $latestVersion;
            $manifest['updated_at'] = now()->toIso8601String();
            $manifest['last_backup_id'] = $backupId;
            $manifest['managed_checksums'] = $verifiedChecksums;
            @mkdir(dirname($manifestPath), 0755, true);
            file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            try {
                \Illuminate\Support\Facades\Artisan::call('view:clear');
            } catch (\Throwable) {
            }

            return response()->json([
                'ok' => true,
                'installed_version' => $latestVersion,
                'backup_id' => $backupId,
                'updated_files' => $updatedFiles,
                'message' => 'Updated successfully to ' . $latestVersion . ' with verified SHA-256 and backup.',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Update failed: ' . $e->getMessage()], 500);
        }
    }

    public function rollbackUpdate(Request $request)
    {
        $manifestPath = base_path('.ezyai/manifest.json');
        $manifest = file_exists($manifestPath) ? (json_decode((string) file_get_contents($manifestPath), true) ?: []) : [];
        $backupId = (string) ($manifest['last_backup_id'] ?? '');
        $backupDir = storage_path('app/ezyai-updates/' . basename($backupId));
        if ($backupId === '' || !is_dir($backupDir)) {
            return response()->json(['ok' => false, 'message' => 'No rollback backup available.'], 404);
        }
        $indexFile = $backupDir . '/backup-index.json';
        $files = file_exists($indexFile)
            ? (json_decode((string) file_get_contents($indexFile), true) ?: [])
            : ['app/Http/Controllers/EzyGeoController.php', 'app/Http/Controllers/EzyAiCopilotController.php', '.ezyai/manifest.json'];
        foreach ($files as $rel) {
            $rel = ltrim((string) $rel, '/');
            if ($rel === '' || str_contains($rel, '..')) continue;
            $src = $backupDir . '/' . $rel;
            if (file_exists($src)) {
                @mkdir(dirname(base_path($rel)), 0755, true);
                @copy($src, base_path($rel));
            }
        }
        try {
            \Illuminate\Support\Facades\Artisan::call('view:clear');
        } catch (\Throwable) {
        }
        $restored = file_exists($manifestPath) ? (json_decode((string) file_get_contents($manifestPath), true) ?: []) : [];
        return response()->json([
            'ok' => true,
            'restored_version' => $restored['version'] ?? 'unknown',
            'message' => 'Previous version restored successfully.',
        ]);
    }
}
