<?php

namespace App\Domain\Agents\Consent;

use App\Enums\CommissionChannel;
use App\Services\Finance\Billing\CommissionPolicy;
use Illuminate\Support\Str;

/**
 * What a restaurant's owner is asked, for somebody who has never heard of RIZQIM: who writes, which restaurant, which agent, what
 * is taken and of what, that nobody is paid in cash, and that telling the code is agreeing. The commission is CommissionPolicy's
 * own. Both names are what an agent or the office typed: a line of letters, never a link, a phone or a line of its own.
 */
final class ConsentText
{
    public const NOT_ME = 'Bu men emasman';

    public const DENIED = 'Rahmat. Bu joy ulanmaydi, RIZQIM tekshiradi.';

    public const STALE = "Bu so'rov eskirgan.";

    /** Stands for the code in what is kept */
    public const HIDDEN = '******';

    /** Where the rates are not one, each is said with what it is for */
    private const WAYS = [
        CommissionChannel::RIZQIM_COURIER->value => 'RIZQIM kuryeri yetkazsa',
        CommissionChannel::OWN_DELIVERY->value => "restoran o'zi yetkazsa",
        CommissionChannel::PICKUP->value => "mijoz o'zi olib ketsa",
    ];

    private const LATIN = [
        'ш' => 'sh', 'ч' => 'ch', 'щ' => 'sh', 'ж' => 'j', 'ю' => 'yu', 'я' => 'ya', 'ё' => 'yo', 'ц' => 'ts', 'х' => 'x', 'ў' => "o'", 'қ' => 'q', 'ғ' => "g'", 'ҳ' => 'h', 'ъ' => "'", 'ь' => '', 'й' => 'y', 'э' => 'e', 'ы' => 'i',
        'Ш' => 'Sh', 'Ч' => 'Ch', 'Щ' => 'Sh', 'Ж' => 'J', 'Ю' => 'Yu', 'Я' => 'Ya', 'Ё' => 'Yo', 'Ц' => 'Ts', 'Х' => 'X', 'Ў' => "O'", 'Қ' => 'Q', 'Ғ' => "G'", 'Ҳ' => 'H', 'Ъ' => "'", 'Ь' => '', 'Й' => 'Y', 'Э' => 'E', 'Ы' => 'I',
    ];

    private function __construct(
        private readonly string $place,
        private readonly string $agent,
        /** @var array<string, string> channel => per cent */
        private readonly array $rates,
    ) {}

    public static function of(string $place, string $agent, CommissionPolicy $commission): self
    {
        $rates = [];
        foreach (array_keys(self::WAYS) as $channel) {
            // "10.00" is said "10"
            $rates[$channel] = (string) preg_replace('/\.(\d*[1-9])?0*$/', '.$1', $commission->defaultRate(CommissionChannel::from($channel)));
            $rates[$channel] = rtrim($rates[$channel], '.');
        }

        return new self($place, $agent, $rates);
    }

    /** In the customers' bot. Plain text: no marks a name could break. */
    public function bot(string $code): string
    {
        return "Assalomu alaykum! Bu xabar RIZQIM nomidan. RIZQIM — odamlar telefondan restoran taomlariga buyurtma beradigan ilova.\n\n"
            . 'RIZQIM agenti ' . self::line($this->agent, 60) . ' «' . self::line($this->place, 80) . "» restoranini ilovaga ulamoqchi va sizni restoran egasi deb ko'rsatdi.\n\n"
            . "Shartlar:\n"
            . "• RIZQIM orqali kelgan har bir buyurtmadan {$this->commission()} komissiya olinadi. U taom summasidan hisoblanadi, yetkazib berish haqidan olinmaydi.\n"
            . "• Hech kimga, agentga ham, naqd pul bermang.\n\n"
            . "Rozi bo'lsangiz, agentga shu kodni ayting: {$code}\n"
            . "Kodni aytsangiz, shu shartlarga rozilik bergan bo'lasiz. Kod 5 daqiqa amal qiladi.\n\n"
            . "Rozi bo'lmasangiz, kodni hech kimga aytmang. Bu restoran sizniki bo'lmasa, «" . self::NOT_ME . '» tugmasini bosing.';
    }

    /** In Latin letters without signs of their own: any other letter more than halves what one SMS holds. */
    public function sms(string $code): string
    {
        return "RIZQIM - telefondan taom buyurtma ilovasi. Agentimiz " . self::latin($this->agent, 30) . ' "' . self::latin($this->place, 30) . '" restoranini ulamoqchi. '
            . "Biz orqali kelgan buyurtmaning taom summasidan {$this->commission()} olamiz. Hech kimga naqd pul bermang. "
            . "Rozi bo'lsangiz, agentga kodni ayting: {$code}. Kodni aytish - rozilik. Restoran sizniki bo'lmasa, aytmang.";
    }

    /**
     * agent_places.consent_terms: the words as they went, without the code.
     *
     * @return array{words: string, commission: array<string, string>, agent: string, place: string}
     */
    public function terms(bool $bot): array
    {
        return ['words' => $bot ? $this->bot(self::HIDDEN) : $this->sms(self::HIDDEN), 'commission' => $this->rates, 'agent' => $this->agent, 'place' => $this->place];
    }

    private function commission(): string
    {
        $one = array_values(array_unique($this->rates));
        if (count($one) === 1) {
            return $one[0] . '%';
        }

        return implode(', ', array_map(fn (string $channel, string $rate) => "{$rate}% (" . self::WAYS[$channel] . ')', array_keys($this->rates), $this->rates));
    }

    private static function line(string $name, int $length): string
    {
        // A link, a user name, and digits enough for a phone or a card: the message goes out as RIZQIM's
        $name = (string) preg_replace(['#\S*(?:://|www\.|t\.me/|@)\S*#iu', '#[\p{L}\p{N}.-]+\.[a-z]{2,}\b\S*#u', '#(?:\p{N}[^\p{L}\p{N}]*){7,}#u'], ' ', $name);
        $name = (string) preg_replace("/[^\p{L}\p{M}\p{N} '’‘ʻʼ`&№-]+/u", ' ', $name);

        return trim(mb_substr(Str::squish($name), 0, $length));
    }

    private static function latin(string $name, int $length): string
    {
        $name = str_replace(['’', '‘', 'ʻ', 'ʼ', '`'], "'", strtr(self::line($name, 80), self::LATIN));

        return self::line(Str::ascii($name), $length);
    }
}
