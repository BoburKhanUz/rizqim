<?php

namespace App\Domain\Agents\People;

/**
 * What an agent agrees to about their own data before the first sign-in, and again when config('agents.consent_version') changes:
 * a changed text needs a new version.
 */
final class AgentAgreement
{
    private const TEXT = "RIZQIM siz haqingizda quyidagilarni saqlaydi: ismingiz, telefon raqamingiz va Telegram hisobingiz; siz qo'shgan joylar va ulardagi ishlaringiz; siz olgan suratlar; yangi joyni xaritada belgilagan paytingizdagi joylashuvingiz.\n\n"
        . "Joylashuvingiz boshqa paytda olinmaydi va kuzatib borilmaydi.\n\n"
        . "Bu ma'lumotlar faqat ishingizni tekshirish va siz bilan bog'lanish uchun ishlatiladi. Ularni RIZQIM ofisi ko'radi, boshqa agentlar va restoranlar ko'rmaydi. Restoran egasiga yuboriladigan rozilik xabarida ismingiz yoziladi.\n\n"
        . "Ma'lumotlaringiz haqida savol bo'lsa yoki ularni o'chirishni istasangiz, RIZQIM ofisiga yozing.";

    public static function version(): string
    {
        return (string) config('agents.consent_version');
    }

    /**
     * @return array{version: string, text: string}
     */
    public static function asked(): array
    {
        return ['version' => self::version(), 'text' => self::TEXT];
    }
}
