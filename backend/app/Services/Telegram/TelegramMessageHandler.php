<?php

namespace App\Services\Telegram;

use App\Domain\Analytics\Attribution\AttributionRecorder;
use App\Domain\Analytics\Attribution\AttributionSource;
use App\Domain\Analytics\StartParam;
use App\Enums\UserRole;
use App\Models\Store;
use App\Models\User;
use App\Services\Auth\AccountBlockedException;
use App\Services\Auth\InviteRefusedException;
use App\Services\Auth\InviteSeats;
use App\Services\Auth\ReferralService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Bot messages: a shared contact (phone verification / registration) and /start with its payloads (referral link,
 * store chat binding, employee invite, welcome). Returns the status the webhook answers with; replies are queued.
 */
class TelegramMessageHandler
{
    public function __construct(
        protected TelegramMessenger $telegram,
        protected ReferralService $referrals
    ) {}

    public function handle(array $message): string
    {
        $chatId = $message['chat']['id'] ?? null;
        $text = $message['text'] ?? '';

        // Handle Contact Sharing
        if (isset($message['contact']) && $chatId) {
            $status = $this->linkContact($message, $chatId);
            if ($status) {
                return $status;
            }
        }

        if (str_starts_with($text, '/start') && $chatId) {
            return $this->start($message, $text, $chatId) ?? 'ignored';
        }

        return 'ignored';
    }

    protected function linkContact(array $message, int|string $chatId): ?string
    {
        $contact = $message['contact'];
        $phoneNumber = $contact['phone_number'];
        $userId = $contact['user_id'] ?? null;
        $senderId = $message['from']['id'] ?? null;

        // Only the sender's own contact (request_contact button) proves the number; any forwarded card is ignored
        if ($userId === null || $senderId === null || (string) $userId !== (string) $senderId) {
            return null;
        }

        $phoneNumber = '+' . ltrim($phoneNumber, '+');

        $linking = app(\App\Services\Auth\AccountLinkingService::class);
        $users = User::where('telegram_id', (string) $senderId)->get();
        $written = true;
        $busy = false;
        if ($users->isNotEmpty()) {
            $written = false;
            foreach ($users as $user) {
                // Phase 9 (C0-S1, H1/H1a): the contact proves the sender's own customer row when nobody else holds the
                // proof of the number, and never replaces a phone the row proved by SMS
                $kept = \App\Domain\CustomerApp\CustomerAppServiceProvider::enabled()
                    && $user->phone_verified_at !== null && $user->phone_verified_via === User::PHONE_VIA_SMS
                    && filled($user->phone) && $user->phone !== $phoneNumber;
                try {
                    $proved = $linking->proveByContact($user, $phoneNumber);
                } catch (LockTimeoutException) {
                    $busy = true;
                    break;
                }
                if ($proved) {
                    // Phase 9 (C0-I1): the contact proved the phone and Telegram the sender: an erased account's marker under either comes back
                    app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->applyTo($user, $phoneNumber, $senderId);
                }
                $written = $written || !$kept;
            }
        } else {
            $newUser = User::create([
                'telegram_id' => (string) $senderId,
                'store_id' => null, // Customers are global
                'name' => trim(($message['from']['first_name'] ?? '') . ' ' . ($message['from']['last_name'] ?? '')),
                'telegram_username' => $message['from']['username'] ?? null,
                'phone' => $phoneNumber,
                'role' => UserRole::CUSTOMER->value,
            ]);
            // The account is registered whatever comes of the proof: its referral and first touch below happen once
            try {
                $proved = $linking->proveByContact($newUser, $phoneNumber);
            } catch (LockTimeoutException) {
                [$proved, $busy] = [false, true];
            }
            if ($proved) {
                app(\App\Domain\Account\Deletion\ErasedAccountMarkers::class)->applyTo($newUser, $phoneNumber, $senderId);
            }

            // Registered here, before the Mini App login could consume a referral parked by /start
            $this->referrals->applyPendingReferral($newUser, (string) $senderId);

            // T3 step 4: the account is created here on the bot path, so its first touch is written here too (the
            // campaign or store link parked by /start). Nothing while attribution is off; never fails the reply
            $touch = app(AttributionRecorder::class)->forNewUser($newUser, (string) $senderId, null, AttributionSource::BOT);
        }

        // Phase 9 (third review, m6): somebody else is proving the same number right now (a sign-in in the customer
        // app holds its lock for more than 5 seconds). Not an error for Telegram: a failed webhook is sent again and
        // again, each time waiting and registering nothing new. The sender is asked to share the number once more
        if ($busy) {
            $this->telegram->sendMessage($chatId, "Raqamingizni hozir tasdiqlab bo'lmadi. Bir daqiqadan keyin tugmani yana bir marta bosing 👇", [
                'reply_markup' => [
                    'keyboard' => [[['text' => '📱 Telefon raqamini yuborish', 'request_contact' => true]]],
                    'resize_keyboard' => true,
                    'one_time_keyboard' => true,
                ],
            ]);

            return 'contact_busy';
        }

        // First remove reply keyboard with a message, then the welcome with the WebApp button (only when the Mini App
        // URL is configured: without it there is nothing to open)
        // (Phase 9: "confirmed" only when a row of the sender was written; the answer depends on the sender's own
        // rows alone, never on who else holds the number)
        $messages = [
            [$written ? "✅ Telefon raqamingiz muvaffaqiyatli tasdiqlandi!" : "Raqamingiz o'zgartirilmadi: hisobingizdagi raqam SMS orqali tasdiqlangan.", [
                'reply_markup' => ['remove_keyboard' => true],
            ]],
        ];
        // A store link brought them: the button opens that store's page
        $orderButton = $this->telegram->webAppButton('🍔 Buyurtma berish', $this->storePath(($touch ?? null)?->storeUuid));
        if ($orderButton) {
            $text = TelegramText::markdown('Buyurtma berishni boshlash uchun quyidagi tugmani bosing 👇');
            $messages[] = [(string) $text, $text->options(['reply_markup' => ['inline_keyboard' => [[$orderButton]]]])];
        }
        $this->telegram->sendMessagesInOrder($chatId, $messages);

        return 'contact_linked';
    }

    protected function start(array $message, string $text, int|string $chatId): ?string
    {
        // Parse command and payload robustly (handles "/start payload" and "/start@bot payload" in groups)
        $parts = preg_split('/\s+/', trim($text), 2);
        $payload = $parts[1] ?? '';
        $senderId = (string) ($message['from']['id'] ?? $chatId);

        // Asked at most once a message, and only by a branch that needs it
        $known = null;
        $hasAccount = function () use ($senderId, &$known): bool {
            return $known ??= User::where('telegram_id', $senderId)->exists();
        };

        // Referral link opened by someone without an account yet: parked until they register
        $referrerId = $this->referrals->referrerIdFromParam($payload, $senderId);
        if ($referrerId !== null && !$hasAccount()) {
            $this->referrals->storePendingReferral($senderId, $referrerId);
        }

        // T3 step 4: a campaign (`c_<code>`) or a store's customer link (`s_<uuid>`). Neither is an invite or the
        // group-binding `store_<uuid>` link below, so those lookups are skipped. Someone without an account yet gets
        // the link parked until they register (only while attribution is on); the welcome is the usual one, with the
        // button opening the store's page for a customer. In a group or channel such a link is nobody's launch (the
        // chat is not a person, and the welcome with its contact button belongs to a private chat): ignored
        $link = StartParam::parse($payload);
        if ($link->attributable()) {
            $chatType = $message['chat']['type'] ?? null;
            if ($chatType !== null ? $chatType !== 'private' : (string) $chatId !== $senderId) {
                return null;
            }
            $recorder = app(AttributionRecorder::class);
            $touch = $recorder->resolve($link);
            if ($touch !== null && AttributionRecorder::enabled() && !$hasAccount()) {
                $recorder->park($senderId, $touch);
            }

            return $this->welcome($chatId, $touch?->storeUuid);
        }

        if (str_starts_with($payload, 'store_')) {
            $token = str_replace('store_', '', $payload);
            $store = Str::isUuid($token) ? Store::where('uuid', $token)->first() : null;

            if ($store) {
                return $this->bindStoreChat($store, $message, $chatId);
            }
        }

        // Support employee invites (either invite_token or raw token starting with emp_)
        $employee = null;
        if (!empty($payload)) {
            $tokenWithoutPrefix = str_replace('invite_', '', $payload);
            // A storeless invite would match the person's global account via "store_id IS NULL" below
            // Review W3 S#2: a blocked placeholder's invite is no invite
            $employee = User::where(function ($q) use ($payload, $tokenWithoutPrefix) {
                $q->where('telegram_invite_token', $payload)
                  ->orWhere('telegram_invite_token', $tokenWithoutPrefix);
            })->whereNotNull('store_id')->whereNull('blocked_at')->first();
        }

        if ($employee) {
            return $this->linkEmployee($employee, $message, $chatId);
        }

        return $this->welcome($chatId);
    }

    protected function bindStoreChat(Store $store, array $message, int|string $chatId): string
    {
        // The store uuid is public and this chat gets every order and its action buttons:
        // only the owner, or a store-wide manager (no branch), may route it; never a blocked one (review W3 S#2)
        $canBindStoreChat = isset($message['from']['id']) && User::where('telegram_id', (string) $message['from']['id'])
            ->where('store_id', $store->id)
            ->whereNull('blocked_at')
            ->where(function ($query) {
                $query->where('role', UserRole::OWNER->value)
                    ->orWhere(fn ($q) => $q->where('role', UserRole::MANAGER->value)->whereNull('branch_id'));
            })
            ->exists();

        if (!$canBindStoreChat) {
            $this->telegram->sendMessage($chatId, "⛔ Bu chatni restoranga faqat shu restoranning egasi yoki filialga biriktirilmagan menejeri bog'lay oladi.");
            return 'store_link_forbidden';
        }

        $previousChatId = $store->telegram_admin_chat_id;
        $store->forceFill(['telegram_admin_chat_id' => $chatId])->save();

        if ($previousChatId && (string) $previousChatId !== (string) $chatId) {
            $this->telegram->sendMessage($previousChatId, "⚠️ {$store->name} restorani buyurtmalari endi boshqa chatga yuboriladi: bu chat restorandan uzildi. Agar buni siz qilmagan bo'lsangiz, restoran egasiga xabar bering.");
        }

        $linked = TelegramText::markdown("✅ *{store}* restorani ushbu chatga muvaffaqiyatli bog'landi!\n\nEndi barcha yangi buyurtmalar va bildirishnomalar shu yerga keladi.", ['store' => $store->name]);
        $this->telegram->sendMessage($chatId, (string) $linked, $linked->options());

        return 'store_linked';
    }

    protected function linkEmployee(User $employee, array $message, int|string $chatId): string
    {
        // Audit S6: the invite binds the PERSON who sent /start (message.from.id), in their private chat with the bot.
        // In a group or channel the chat id is not a person: nothing is bound and the invite stays
        $senderId = isset($message['from']['id']) ? (string) $message['from']['id'] : null;
        $chatType = $message['chat']['type'] ?? null;
        if ($senderId === null || ($chatType !== null ? $chatType !== 'private' : (string) $chatId !== $senderId)) {
            $this->telegram->sendMessage($chatId, "ℹ️ Taklif havolasini bot bilan shaxsiy chatda oching.");

            return 'employee_link_private_only';
        }

        // One transaction: the refusals, the release of the person's stale seats in other stores (a deleted or
        // switched-off store, blocked there: InviteSeats::release, audited) and the new seat happen together or not
        // at all. Messages are sent after it.
        try {
            $account = DB::transaction(function () use ($employee, $senderId, $message) {
                // Review W3 S#2: someone blocked in this store gets neither a fresh account nor a new role through an
                // invite (the invite is left as it is for the person it was meant for)
                $blockedHere = User::where('store_id', $employee->store_id)
                    ->where('telegram_id', $senderId)
                    ->where('id', '!=', $employee->id)
                    ->whereNotNull('blocked_at')
                    ->exists();
                if ($blockedHere) {
                    throw new AccountBlockedException();
                }

                // Audit S1: an invite never takes this Telegram id away from a live account in another store (it used
                // to unlink it, an owner included) and never changes an owner's role; the invite stays as it is
                if ($refusal = InviteRefusedException::for($employee, $senderId)) {
                    throw $refusal;
                }
                app(InviteSeats::class)->release($employee, $senderId);

                // Check if this telegram_id is already bound to this store
                $alreadyExists = User::where('store_id', $employee->store_id)
                    ->where('telegram_id', $senderId)
                    ->where('id', '!=', $employee->id)
                    ->first();

                if ($alreadyExists) {
                    // Update existing user with new role, branch, and name, and clean up the dummy/temp employee row
                    // (its keshbek, balance and referred friends, moves to the account first: User::mergeInviteInto)
                    $employee->mergeInviteInto($alreadyExists, [
                        'role' => $employee->role,
                        'branch_id' => $employee->branch_id,
                        'name' => $employee->name,
                    ]);

                    return $alreadyExists;
                }

                $employee->update([
                    'telegram_id' => $senderId,
                    'telegram_username' => $message['from']['username'] ?? null,
                    'telegram_invite_token' => null,
                ]);

                return null;
            });
        } catch (AccountBlockedException) {
            $this->telegram->sendMessage($chatId, "⛔ Hisobingiz bloklangan. Savollar bo'lsa, RIZQIM yordam xizmatiga murojaat qiling.");

            return 'employee_link_blocked';
        } catch (InviteRefusedException $refusal) {
            $this->telegram->sendMessage($chatId, '⛔ ' . $refusal->getMessage());

            return 'employee_link_refused';
        }

        if ($account !== null) {
            if ($this->telegram->isConfigured()) {
                $welcome = TelegramText::markdown("✅ *Rolingiz yangilandi!*\n\nSiz muvaffaqiyatli *{role}* roliga o'tdingiz!\nDo'kon: {store}", [
                    'role' => $account->role->label(),
                    'store' => $account->store->name ?? "Noma'lum",
                ]);
                $this->telegram->sendMessage($chatId, (string) $welcome, $welcome->options());
            }

            return 'employee_linked';
        }

        if ($this->telegram->isConfigured()) {
            $welcome = TelegramText::markdown("✅ *Tabriklaymiz!*\n\nSiz muvaffaqiyatli *{role}* sifatida ro'yxatdan o'tdingiz!\nDo'kon: {store}", [
                'role' => $employee->role->label(),
                'store' => $employee->store->name ?? "Noma'lum",
            ]);
            $this->telegram->sendMessage($chatId, (string) $welcome, $welcome->options());
        }

        return 'employee_linked';
    }

    /**
     * A customer without a verified phone is asked for it first; everyone else gets the Mini App button for their role.
     */
    protected function welcome(int|string $chatId, ?string $storeUuid = null): ?string
    {
        if (!$this->telegram->isConfigured()) {
            return null;
        }

        // Identify user role from database (Prioritize super admin if multiple records exist)
        $existingUser = User::where('telegram_id', $chatId)
            ->orderByRaw("CASE WHEN role = 'super_admin' THEN 1 ELSE 0 END DESC")
            ->first();
        $role = $existingUser ? $existingUser->role->value : 'customer';

        if ($role === 'customer' && (!$existingUser || !$existingUser->phone)) {
            $welcomeText = TelegramText::markdown("👋 *Assalomu alaykum!*\n\nBizning mazali taomlarimizga buyurtma berish uchun iltimos, pastdagi tugmani bosib telefon raqamingizni tasdiqlang 👇\n\n")
                ->with($this->consentNotice());
            $keyboard = [
                'keyboard' => [
                    [
                        ['text' => '📱 Telefon raqamini yuborish', 'request_contact' => true]
                    ]
                ],
                'resize_keyboard' => true,
                'one_time_keyboard' => true
            ];

            $this->telegram->sendMessage($chatId, (string) $welcomeText, $welcomeText->options([
                'reply_markup' => $keyboard,
                // Two links in the text: their previews would push the prompt away
                'link_preview_options' => ['is_disabled' => true],
            ]));
            return 'request_contact_sent';
        }

        if (in_array($role, [UserRole::OWNER->value, UserRole::MANAGER->value, UserRole::SUPER_ADMIN->value])) {
            $welcomeText = TelegramText::markdown("👋 *Assalomu alaykum, {name}!*\n\nTizimga xush kelibsiz. Boshqaruv paneliga kirish uchun quyidagi tugmani bosing 👇", ['name' => $existingUser->name]);
            $buttonText = '⚙️ Boshqaruv paneli';
        } elseif ($role === UserRole::COURIER->value) {
            $welcomeText = TelegramText::markdown("👋 *Assalomu alaykum, {name}!*\n\nYangi buyurtmalarni qabul qilish va yetkazib berish holatini boshqarish uchun quyidagi tugmani bosing 👇", ['name' => $existingUser->name]);
            $buttonText = '🛵 Kuryer paneli';
        } else {
            // Customer with phone
            $welcomeText = TelegramText::markdown("👋 *Assalomu alaykum!*\n\nBizning o'ta mazali va issiqqina fast-foodlarimizdan buyurtma berish uchun quyidagi tugmani bosing va ilovani ishga tushiring! 👇");
            $buttonText = '🍔 Buyurtma berish';
            $path = $this->storePath($storeUuid);
        }

        // Every welcome below points at the Mini App button: without a configured Mini App URL none is sent
        $button = $this->telegram->webAppButton($buttonText, $path ?? '');
        if (!$button) {
            Log::warning('Telegram welcome not sent: TELEGRAM_WEBAPP_URL is not set, so there is no Mini App to open.');
            return 'webapp_url_missing';
        }

        $this->telegram->sendMessage($chatId, (string) $welcomeText, $welcomeText->options(['reply_markup' => ['inline_keyboard' => [[$button]]]]));
        return 'welcome_sent';
    }

    /** The Mini App page of a store (customer/miniapp route /store/:uuid), or the home page */
    protected function storePath(?string $storeUuid): string
    {
        return $storeUuid !== null ? '/store/' . $storeUuid : '';
    }

    /**
     * "Click = consent": sending the phone number accepts the Terms of Use and the Privacy Policy on the public site
     * (services.site.url). The bot speaks Uzbek only.
     */
    protected function consentNotice(): TelegramText
    {
        // An empty SITE_URL= line still means the public site, never a relative link
        $base = rtrim((string) (config('services.site.url') ?: 'https://rizqim.uz'), '/');

        return TelegramText::markdown('Telefon raqamingizni yuborib, siz [Foydalanish shartlari]({terms}) va [Maxfiylik siyosati]({privacy})ga rozilik bildirasiz.', [
            'terms' => $base . '/shartlar',
            'privacy' => $base . '/maxfiylik',
        ]);
    }
}
