<?php

namespace App\Domain\Agents\Enums;

/**
 * Every refusal of the agents' app and of its part of the control centre: the word the clients read (`data.reason`), its
 * HTTP status and the sentence people see. One place for all of them; thrown as App\Domain\Agents\AgentRefusal.
 */
enum AgentReason: string
{
    case NOT_FOUND = 'not_found';
    case NOT_AGENT = 'not_agent';

    // The sign-in
    case NOT_INVITED = 'not_invited';
    case INVITE_USED = 'invite_used';
    case INVITE_EXPIRED = 'invite_expired';
    case BLOCKED = 'blocked';
    case LAUNCH_INVALID = 'launch_invalid';

    // The draft
    case NAME_SHORT = 'name_short';
    case VERSION_CHANGED = 'version_changed';
    case NOT_EDITABLE = 'not_editable';
    case PLACE_EXISTS = 'place_exists';
    case TOO_MANY_PLACES = 'too_many_places';
    case PICTURE_UNREADABLE = 'picture_unreadable';

    // The owner's consent
    case PHONE_CONNECTED = 'phone_connected';
    case PHONE_RESERVED = 'phone_reserved';
    case ALREADY_AGREED = 'already_agreed';
    case PHONE_INVALID = 'phone_invalid';
    case OWN_PHONE = 'own_phone';
    case TOO_MANY_CODES = 'too_many_codes';
    case SMS_UNAVAILABLE = 'sms_unavailable';
    case CODE_INVALID = 'code_invalid';
    case CODE_EXPIRED = 'code_expired';

    // Sending, opening, giving up
    case INCOMPLETE = 'incomplete';
    case RESERVATION_OVER = 'reservation_over';
    case NOT_APPROVED = 'not_approved';
    case TEST_RUNNING = 'test_running';
    case NO_DISH = 'no_dish';
    case STORE_CLOSED_NOW = 'store_closed_now';
    case CHECKS_MISSING = 'checks_missing';
    case ALREADY_OPEN = 'already_open';
    case SENT = 'sent';
    case NOT_LEAD = 'not_lead';

    // The office
    case AGENT_EXISTS = 'agent_exists';
    case ALREADY_JOINED = 'already_joined';
    case TARGET_NOT_ACTIVE = 'target_not_active';
    case OWN_PLACE = 'own_place';
    case NOT_CALLED = 'not_called';
    case TIN_INVALID = 'tin_invalid';
    case NOT_IN_REVIEW = 'not_in_review';
    case DUPLICATE = 'duplicate';
    case OWNER_PHONE_TAKEN = 'owner_phone_taken';
    case OWNER_PHONE_EMPLOYEE = 'owner_phone_employee';
    case AGENT_PHONE = 'agent_phone';
    case HAS_AGENT = 'has_agent';
    case APPLICATION_CLOSED = 'application_closed';

    // The pay: contracts, lists, corrections, disputes
    case CONTRACT_OVERLAP = 'contract_overlap';
    case CONTRACT_EARNED = 'contract_earned';
    case NO_CONTRACT = 'no_contract';
    case PAYDAY_UNSET = 'payday_unset';
    case TAX_UNSET = 'tax_unset';
    case PERIOD_OPEN = 'period_open';
    case NOTHING_TO_PAY = 'nothing_to_pay';
    case LIST_EXISTS = 'list_exists';
    case LIST_BEING_MADE = 'list_being_made';
    case LIST_DECIDED = 'list_decided';
    case LIST_NOT_APPROVED = 'list_not_approved';
    case ALREADY_PAID = 'already_paid';
    case FOUR_EYES = 'four_eyes';
    case OWN_CORRECTION = 'own_correction';
    case OWN_PAY = 'own_pay';
    case SUPERADMIN_ONLY = 'superadmin_only';
    case ONLY_SUPERADMIN = 'only_superadmin';
    case DISPUTE_OPEN = 'dispute_open';
    case DISPUTE_ANSWERED = 'dispute_answered';

    public function status(): int
    {
        return match ($this) {
            self::NOT_FOUND => 404,
            self::NOT_AGENT, self::NOT_INVITED, self::INVITE_USED, self::INVITE_EXPIRED, self::BLOCKED,
            self::FOUR_EYES, self::OWN_CORRECTION, self::OWN_PAY, self::SUPERADMIN_ONLY, self::ONLY_SUPERADMIN => 403,
            self::LAUNCH_INVALID, self::NAME_SHORT, self::PICTURE_UNREADABLE, self::PHONE_INVALID, self::OWN_PHONE, self::CODE_INVALID,
            self::CODE_EXPIRED, self::INCOMPLETE, self::CHECKS_MISSING, self::NOT_CALLED, self::TIN_INVALID,
            self::PAYDAY_UNSET, self::TAX_UNSET, self::PERIOD_OPEN, self::NOTHING_TO_PAY => 422,
            self::TOO_MANY_PLACES, self::TOO_MANY_CODES => 429,
            self::SMS_UNAVAILABLE => 503,
            default => 409,
        };
    }

    public function text(): string
    {
        return match ($this) {
            self::NOT_FOUND => 'Topilmadi.',
            self::NOT_AGENT => "Bu bo'lim faqat RIZQIM agentlari uchun.",

            self::NOT_INVITED => "Siz hali RIZQIM agenti emassiz. Ofisdan taklif havolasini so'rang.",
            self::INVITE_USED => "Bu taklif havolasi ishlatilgan. Ofisdan yangisini so'rang.",
            self::INVITE_EXPIRED => "Taklif havolasining muddati tugagan. Ofisdan yangisini so'rang.",
            self::BLOCKED => "Ilovaga kirish to'xtatilgan. Ofisga murojaat qiling.",
            self::LAUNCH_INVALID => "Telegram orqali kirib bo'lmadi. Ilovani yopib, botdan qayta oching.",

            self::NAME_SHORT => 'Kamida 3 ta harf yozing.',
            self::VERSION_CHANGED => "Bu joy boshqa qurilmada o'zgartirilgan. Yangi holati yuklandi.",
            self::NOT_EDITABLE => "Bu joyni hozir o'zgartirib bo'lmaydi.",
            self::PLACE_EXISTS => "Bu joy allaqachon qo'shilgan.",
            self::TOO_MANY_PLACES => "Bugun qo'shish mumkin bo'lgan yangi joylar tugadi. Ertaga davom eting.",
            self::PICTURE_UNREADABLE => "Rasmni o'qib bo'lmadi. Qayta suratga oling.",

            self::PHONE_CONNECTED => 'Bu raqamda RIZQIMga ulangan restoran bor. Ofisga yozing.',
            self::PHONE_RESERVED => 'Bu restoran boshqa agentda.',
            self::ALREADY_AGREED => 'Restoran egasi allaqachon rozilik bergan.',
            self::PHONE_INVALID => "Telefon raqami noto'g'ri. Masalan: +998 90 123 45 67.",
            self::OWN_PHONE => 'Bu RIZQIM agentining raqami. Restoran egasining raqamini yozing.',
            self::TOO_MANY_CODES => "Bu raqamga hozircha boshqa kod yuborib bo'lmaydi. Keyinroq urinib ko'ring.",
            self::SMS_UNAVAILABLE => "Kod yuborilmadi. Birozdan so'ng qayta urinib ko'ring.",
            self::CODE_INVALID => "Kod noto'g'ri. Restoran egasidan kodni qayta so'rang.",
            self::CODE_EXPIRED => 'Kodning muddati tugagan. Yangi kod yuboring.',

            self::INCOMPLETE => "Hali hammasi to'ldirilmagan.",
            self::RESERVATION_OVER => 'Bu joyni band qilish muddati tugagan. Ofisga yozing.',
            self::NOT_APPROVED => 'Ofis bu joyni hali tasdiqlamagan.',
            self::TEST_RUNNING => 'Sinov buyurtma yuborilgan. Restoran qabul qilishini kuting.',
            self::NO_DISH => "Sotuvda taom yo'q, sinov buyurtma yuborib bo'lmaydi.",
            self::STORE_CLOSED_NOW => 'Restoran hozir ish vaqtida emas. Sinov buyurtmani ish vaqtida yuboring.',
            self::CHECKS_MISSING => 'Ochishdan oldin hamma tekshiruv tugashi kerak.',
            self::ALREADY_OPEN => 'Bu restoran allaqachon ochilgan.',
            self::SENT => 'Bu joy ofisda tekshirilmoqda. Avval ofis uni qaytarishi kerak.',
            self::NOT_LEAD => 'Bu joy saytdan kelgan ariza emas.',

            self::AGENT_EXISTS => 'Bu telefon raqamli agent allaqachon bor.',
            self::ALREADY_JOINED => 'Agent ilovaga kirgan, yangi taklif kerak emas.',
            self::TARGET_NOT_ACTIVE => 'Tanlangan agent ishlamayapti. Ilovaga kirgan agentni tanlang.',
            self::OWN_PLACE => "Tanlangan agentning o'zi shu restoran egasi yoki xodimi. Boshqa agentni tanlang.",
            self::NOT_CALLED => "Avval restoran egasiga qo'ng'iroq qiling.",
            self::TIN_INVALID => "STIR 9 ta raqamdan iborat bo'lishi kerak.",
            self::NOT_IN_REVIEW => 'Bu joy tekshiruvda emas.',
            self::DUPLICATE => 'Bu restoran allaqachon ulangan.',
            self::OWNER_PHONE_TAKEN => 'Bu telefon raqamda boshqa restoranning hisobi bor.',
            self::OWNER_PHONE_EMPLOYEE => 'Bu telefon raqam boshqa restoran xodimining hisobida. Shu odam ekanini tasdiqlang.',
            self::AGENT_PHONE => 'Bu joydagi telefon raqam RIZQIM agentiniki. Joyni agentga qaytaring.',
            self::HAS_AGENT => 'Bu ariza boshqa agentga berilgan.',
            self::APPLICATION_CLOSED => 'Bu ariza yopilgan.',

            self::CONTRACT_OVERLAP => "Bu kunlarda agentning boshqa shartnomasi bor. Sanalarni tekshiring.",
            self::CONTRACT_EARNED => "Bu shartnoma bo'yicha haq yozilgan, uni bunday o'zgartirib bo'lmaydi.",
            self::NO_CONTRACT => 'Bu agentning shartnomasi kiritilmagan. Avval shartnomani kiriting.',
            self::PAYDAY_UNSET => "To'lov kuni belgilanmagan. Uni Tizim sozlamalarida, Agentlar bo'limida kiriting.",
            self::TAX_UNSET => "Soliq foizlari belgilanmagan. Ularni Tizim sozlamalarida, Agentlar bo'limida kiriting.",
            self::PERIOD_OPEN => "Bu davr hali tugamagan. Ro'yxat davr tugagandan keyin tuziladi.",
            self::NOTHING_TO_PAY => "Bu davr uchun to'lanadigan haq yo'q.",
            self::LIST_EXISTS => "Bu davr uchun ro'yxat tuzilgan.",
            self::LIST_BEING_MADE => "Ro'yxat tuzilyapti, bir daqiqadan keyin qarang.",
            self::LIST_DECIDED => "Bu ro'yxat bo'yicha qaror qilingan.",
            self::LIST_NOT_APPROVED => "Ro'yxat hali tasdiqlanmagan.",
            self::ALREADY_PAID => "Bu agentga to'langan deb belgilangan.",
            self::FOUR_EYES => "Ro'yxatni siz tuzgansiz. Uni boshqa odam tasdiqlashi kerak.",
            self::OWN_CORRECTION => "Bu ro'yxatda siz yozgan tuzatish bor. Uni boshqa odam tasdiqlashi kerak.",
            self::OWN_PAY => "Bu ro'yxatda o'zingizning haqingiz ham bor. Uni boshqa superadmin tasdiqlashi kerak.",
            self::SUPERADMIN_ONLY => "Ro'yxatni faqat superadmin tasdiqlaydi.",
            self::ONLY_SUPERADMIN => "Hozir superadmin faqat siz: ro'yxatni siz tasdiqlaysiz, shuning uchun tuzatishni boshqa xodim yozishi kerak.",
            self::DISPUTE_OPEN => 'Bu haqda yozgansiz. Ofis javobini kuting.',
            self::DISPUTE_ANSWERED => "Bu e'tirozga javob berilgan.",
        };
    }
}
