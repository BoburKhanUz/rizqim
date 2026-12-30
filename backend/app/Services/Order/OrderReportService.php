<?php

namespace App\Services\Order;

use App\Jobs\SendOrderReport;
use App\Models\Category;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Telegram\TelegramText;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The orders CSV report an owner/manager gets in Telegram. The request only queues it (SendOrderReport); the
 * worker builds it as of the request's time and sends it as a document.
 */
class OrderReportService
{
    // Orders (with their items, products and people) held in memory at once while the CSV is written
    private const CHUNK = 200;

    /**
     * Where the report goes: the user's own chat, else the store's admin chat.
     */
    public function chatIdFor(User $user): int|string|null
    {
        return $user->telegram_id ?: Store::find($user->store_id)?->telegram_admin_chat_id;
    }

    /**
     * Whether the chat is the user's own Telegram chat (chatIdFor falls back to the store's admin group otherwise).
     */
    public function isPrivateChat(User $user, int|string $chatId): bool
    {
        return $user->telegram_id !== null && $user->telegram_id !== '' && (string) $user->telegram_id === (string) $chatId;
    }

    /**
     * @param array $input timeframe (today|weekly|monthly|yearly|custom), start_date, end_date
     */
    public function queue(User $user, int|string $chatId, array $input): void
    {
        // On its own queue (config orders.reports.queue, see SendOrderReport), so a long report never holds up Telegram alerts
        SendOrderReport::dispatch(
            (int) $user->store_id,
            // P2-33: a branch manager's branch, or the terminal's branch for a PIN session
            app(\App\Services\Auth\PermissionService::class)->actingBranchId($user),
            (string) $input['timeframe'],
            $input['start_date'] ?? null,
            $input['end_date'] ?? null,
            $chatId,
            now()->toImmutable(),
            // Customer name and phone go only to the requester's own private chat, never to the store's group
            $this->isPrivateChat($user, $chatId),
        );
    }

    /**
     * The store's (a branch's) orders updated within the timeframe. A custom timeframe needs both dates (the export
     * endpoint requires them); without them it covers every order.
     *
     * @return Builder<Order>
     */
    public function query(int $storeId, ?int $branchId, string $timeframe, ?string $startDate, ?string $endDate, CarbonInterface $asOf): Builder
    {
        $query = Order::where('store_id', $storeId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        // Wave M3: "today" and a custom period are the store's local calendar days (as the owner's analytics read
        // them), not UTC dates: in Asia/Tashkent a UTC date runs 05:00 to 05:00 local
        $timezone = StoreTimezone::of(Store::find($storeId));
        $utc = fn (CarbonInterface $at) => $at->copy()->utc()->format('Y-m-d H:i:s');
        if ($timeframe === 'today') {
            $day = CarbonImmutable::instance($asOf)->setTimezone($timezone)->startOfDay();
            $query->where('updated_at', '>=', $utc($day))->where('updated_at', '<', $utc($day->addDay()));
        } elseif ($timeframe === 'weekly') {
            $query->where('updated_at', '>=', $asOf->copy()->subDays(7));
        } elseif ($timeframe === 'monthly') {
            $query->where('updated_at', '>=', $asOf->copy()->subDays(30));
        } elseif ($timeframe === 'yearly') {
            $query->where('updated_at', '>=', $asOf->copy()->subDays(365));
        } elseif ($timeframe === 'custom' && $startDate && $endDate) {
            $start = CarbonImmutable::parse($startDate, $timezone)->startOfDay();
            $end = CarbonImmutable::parse($endDate, $timezone)->addDay()->startOfDay();
            $query->where('updated_at', '>=', $utc($start))->where('updated_at', '<', $utc($end));
        }

        return $query;
    }

    /**
     * The report: the CSV, newest order first, written to a temporary stream (kept on disk past a few MB) a chunk of
     * orders at a time, so a long period never sits in memory at once; and the caption with its totals.
     *
     * @param bool $withCustomer customer name and phone columns: only for the requester's private chat
     * @return array{csv: resource, caption: TelegramText}
     */
    public function build(int $storeId, ?int $branchId, string $timeframe, ?string $startDate, ?string $endDate, CarbonInterface $asOf, bool $withCustomer = false): array
    {
        $csv = fopen('php://temp/maxmemory:' . (4 * 1024 * 1024), 'w+b');
        $totals = ['delivered' => 0, 'canceled' => 0, 'revenue' => Money::zero()];

        $orders = $this->query($storeId, $branchId, $timeframe, $startDate, $endDate, $asOf)
            ->with(['items.variant.product.category', 'user', 'courier'])
            ->lazyByIdDesc(self::CHUNK);
        $store = Store::find($storeId);

        $this->writeCsv($csv, $orders, function (Order $order) use (&$totals) {
            $status = $order->status->value;
            if ($status === 'delivered') {
                $totals['delivered']++;
                $totals['revenue'] = $totals['revenue']->plus(Money::of($order->total_price));
            } elseif ($status === 'canceled') {
                $totals['canceled']++;
            }
        }, $withCustomer, StoreTimezone::of($store));
        rewind($csv);

        return [
            'csv' => $csv,
            'caption' => $this->caption($store?->name, $timeframe, $startDate, $endDate, $totals),
        ];
    }

    /**
     * One row per order with a column of items per category; UTF-8 BOM so Excel reads Uzbek/Russian text.
     *
     * @param resource $file
     * @param iterable<Order> $orders
     * @param callable(Order): void $each called with every order written
     * @param bool $withCustomer false (the default) leaves out the customer name and phone: personal data
     * @param string|null $timezone the store's, for the time an order was placed at; null: Asia/Tashkent
     */
    public function writeCsv($file, iterable $orders, callable $each, bool $withCustomer = false, ?string $timezone = null): void
    {
        fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM

        $categories = Category::all();

        // Header columns starting with base columns
        $headers = ['Buyurtma raqami'];
        if ($withCustomer) {
            $headers[] = 'Mijoz nomi';
            $headers[] = 'Telefon';
        }
        $headers[] = 'Sana';

        // Dynamically add a column for each category
        foreach ($categories as $category) {
            $headers[] = $category->name . " (Mahsulotlar)";
        }

        // Base tail columns
        $headers[] = 'Yetkazish xizmati (so\'m)';
        $headers[] = 'Jami Summa (so\'m)';
        $headers[] = 'To\'lov Usuli';
        $headers[] = 'Kuryer';
        $headers[] = 'Holati';

        fputcsv($file, $headers);

        foreach ($orders as $order) {
            $row = ["#" . $order->short_code];
            if ($withCustomer) {
                $row[] = $order->user->name ?? 'Mijoz';
                $row[] = $order->user->phone ?? '-';
            }
            $row[] = $order->created_at->copy()->setTimezone(StoreTimezone::orDefault($timezone))->format('Y-m-d H:i');

            // For each category, collect the items of the order belonging to it
            foreach ($categories as $category) {
                $categoryItems = [];
                foreach ($order->items as $item) {
                    // The product's real category; a line without one lands in no category column
                    $itemCategoryName = $item->variant?->product?->category?->name;
                    if (!$itemCategoryName) {
                        continue;
                    }

                    if (strtolower($itemCategoryName) === strtolower($category->name)) {
                        // P1-21: weight and modifiers as sold ("1.5 kg Osh", "2x Burger (Pishloq)")
                        $categoryItems[] = $item->displayLine() . " (" . number_format(Money::of($item->total_price)->toFloat(), 0, '.', '') . " so\'m)";
                    }
                }
                $row[] = implode("\n", $categoryItems);
            }

            // Append tail items
            $row[] = number_format(Money::of($order->delivery_price ?? 0)->toFloat(), 0, '.', '');
            $row[] = number_format(Money::of($order->total_price)->toFloat(), 0, '.', '');
            $row[] = strtoupper($order->payment_method ?? 'CASH');
            $row[] = $order->courier->name ?? '-';
            $row[] = strtoupper($order->status->value ?? $order->status);

            fputcsv($file, $row);
            $each($order);
        }
    }

    /**
     * Revenue of the delivered orders and the delivered/cancelled counts, as the document's caption.
     *
     * @param array{delivered: int, canceled: int, revenue: Money} $totals
     */
    public function caption(?string $storeName, string $timeframe, ?string $startDate, ?string $endDate, array $totals): TelegramText
    {
        return TelegramText::markdown("📊 *{store} - Hisoboti*\n\n"
            . "📅 *Davr:* {period}\n"
            . "💰 *Jami tushum:* {revenue} so'm\n"
            . "✅ *Yetkazilgan:* {delivered} ta\n"
            . "❌ *Bekor qilingan:* {canceled} ta\n\n"
            . "📁 _Barcha ma'lumotlar CSV (Excel'da ochiladi) faylida biriktirildi._", [
                'store' => $storeName ?? 'Restoran',
                'period' => $timeframe === 'custom' ? $startDate . " dan " . $endDate . " gacha" : strtoupper($timeframe),
                'revenue' => number_format($totals['revenue']->toFloat(), 0, '.', ' '),
                'delivered' => $totals['delivered'],
                'canceled' => $totals['canceled'],
            ]);
    }

    public function filename(string $timeframe, CarbonInterface $asOf): string
    {
        return "report_{$timeframe}_" . $asOf->format('Y_m_d') . ".csv";
    }
}
