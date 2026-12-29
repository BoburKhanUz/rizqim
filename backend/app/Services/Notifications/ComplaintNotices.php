<?php

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Models\Complaint;
use App\Models\ComplaintReply;
use App\Services\Admin\Customers\ComplaintLabels;
use App\Services\Push\PushContent;
use App\Services\Telegram\TelegramMessenger;
use Closure;
use Throwable;

/**
 * L wave: who hears what of a complaint. A new one: the store (StoreNotices). The store's answer, RIZQIM's answer and the
 * resolution: the customer, by Telegram and the app's push, with a row in their feed; the customer's own step
 * (escalate) tells the customer nothing. Called after the change is saved; nothing here ever fails it.
 */
class ComplaintNotices
{
    /** NotificationLog types, worded by NotificationFeedService */
    public const FILED = 'complaint_new';

    public const STORE_ANSWERED = 'complaint_reply';

    public const TEAM_ANSWERED = 'admin_complaint_reply';

    public const RESOLVED = 'complaint_resolved';

    /** The type a push carries: the customer's app opens the complaints with it */
    public const PUSH = 'complaint';

    public function __construct(
        private readonly StoreNotices $store,
        private readonly NotificationRouter $router,
        private readonly TelegramMessenger $telegram,
    ) {}

    public function filed(Complaint $complaint): void
    {
        $this->quietly(function () use ($complaint) {
            $order = $complaint->order;
            if ($order === null) {
                return;
            }
            $what = ComplaintLabels::type($complaint->type);
            $this->store->send(
                $order,
                "⚠️ Yangi shikoyat\nBuyurtma #{$order->short_code}\n{$what}\n\n«" . trim((string) $complaint->description) . "»\n\n"
                    . "Mijozga javob yozing: hamkor panelida «Shikoyatlar» yoki Mini App'da Profil → Shikoyatlar.",
                new PushContent('Yangi shikoyat', "#{$order->short_code}: {$what}. " . self::short((string) $complaint->description), $this->data($complaint), "complaint-{$complaint->uuid}"),
                self::FILED,
            );
        });
    }

    public function storeAnswered(Complaint $complaint): void
    {
        $this->customer($complaint, self::STORE_ANSWERED, 'Shikoyatingizga javob keldi', '✍️ Ovqatxona shikoyatingizga javob berdi', (string) $complaint->reply,
            "Javob to'g'ri kelmasa, shikoyatni RIZQIM'ga yuboring: Profil → Shikoyatlar.");
    }

    public function resolved(Complaint $complaint): void
    {
        $this->customer($complaint, self::RESOLVED, 'Shikoyatingiz hal qilindi', '✅ RIZQIM shikoyatingizni hal qildi', (string) $complaint->resolution_comment);
    }

    /**
     * RIZQIM's answer. When $byTelegram, ComplaintInbox::reply sends the message itself, whatever is switched off, and
     * its outcome is the row of the feed.
     */
    public function teamAnswered(Complaint $complaint, ComplaintReply $reply, bool $byTelegram): void
    {
        $this->customer($complaint, self::TEAM_ANSWERED, 'RIZQIM javob berdi', null, $reply->body, keep: !$byTelegram);
    }

    /** @param  string|null  $head  the first line of the Telegram message; null: no Telegram message */
    private function customer(Complaint $complaint, string $type, string $title, ?string $head, string $text, string $tail = '', bool $keep = true): void
    {
        $this->quietly(function () use ($complaint, $type, $title, $head, $text, $tail, $keep) {
            $complaint->loadMissing(['user', 'order:id,uuid,short_code']);
            $user = $complaint->user;
            if ($user === null) {
                return;
            }
            $code = $complaint->order?->short_code;
            $button = $this->telegram->webAppButton("Shikoyatni ko'rish", '/complaints');
            $this->router->send($user, new NotificationMessage(
                NotificationType::ORDER_UPDATES,
                telegram: $head === null ? null : new TelegramContent(
                    $head . ($code !== null ? "\nBuyurtma #{$code}" : '') . "\n\n" . trim($text) . ($tail !== '' ? "\n\n{$tail}" : ''),
                    ['reply_markup' => $button !== null ? ['inline_keyboard' => [[$button]]] : []],
                ),
                push: new PushContent($title, ($code !== null ? "#{$code}: " : '') . self::short($text), $this->data($complaint), "complaint-{$complaint->uuid}"),
            ));
            if ($keep) {
                StoreNotices::keep((int) $user->id, (int) $complaint->order_id, $type);
            }
        });
    }

    /** @return array<string, string> */
    private function data(Complaint $complaint): array
    {
        return ['type' => self::PUSH, 'complaint_uuid' => (string) $complaint->uuid, 'order_uuid' => (string) $complaint->order?->uuid];
    }

    private static function short(string $text): string
    {
        return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 160, '…');
    }

    private function quietly(Closure $tell): void
    {
        try {
            $tell();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
