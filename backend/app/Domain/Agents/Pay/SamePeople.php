<?php

namespace App\Domain\Agents\Pay;

use App\Models\User;
use App\Services\Admin\Stores\ApplicationPipeline;
use Illuminate\Support\Collection;

/** Somebody by every phone and Telegram they are known to have: an account has one of each, a person may have several accounts. */
final readonly class SamePeople
{
    /**
     * @param  array<string, true>  $phones  normalized
     * @param  array<string, true>  $telegrams
     */
    private function __construct(private array $phones, private array $telegrams) {}

    /**
     * The phones of these people and of every account with their Telegram, and the Telegram ids of every account with their phone.
     *
     * @param  Collection<int, covariant object{phone: string|null, telegram_id: int|string|null}>  $people
     */
    public static function of(Collection $people): self
    {
        $phones = $people->map(fn (object $one) => self::phone($one->phone))->filter()->unique()->values();
        $telegrams = $people->map(fn (object $one) => (string) $one->telegram_id)->filter()->unique()->values();
        $same = User::query()->where(fn ($query) => $query->whereIn('phone', $phones)->orWhereIn('telegram_id', $telegrams))->get(['phone', 'telegram_id']);

        return new self(
            array_fill_keys($phones->merge($same->map(fn (User $user) => self::phone($user->phone)))->filter()->all(), true),
            array_fill_keys($telegrams->merge($same->map(fn (User $user) => (string) $user->telegram_id))->filter()->all(), true),
        );
    }

    public function with(self $others): self
    {
        return new self($this->phones + $others->phones, $this->telegrams + $others->telegrams);
    }

    public function has(?string $phone, int|string|null $telegramId): bool
    {
        return isset($this->phones[self::phone($phone)]) || isset($this->telegrams[(string) $telegramId]);
    }

    private static function phone(?string $phone): string
    {
        return $phone !== null ? ApplicationPipeline::normalizePhone($phone) ?? '' : '';
    }
}
