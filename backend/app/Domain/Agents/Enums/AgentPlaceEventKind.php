<?php

namespace App\Domain\Agents\Enums;

/** What happened to a place (agent_place_events.kind): "Tarix" in the app. */
enum AgentPlaceEventKind: string
{
    case CREATED = 'created';
    case CONSENTED = 'consented';
    case DENIED = 'denied';
    case SUBMITTED = 'submitted';
    case RETURNED = 'returned';
    case APPROVED = 'approved';
    case TEST_PASSED = 'test_passed';
    case OPENED = 'opened';
    case MOVED = 'moved';
    case RELEASED = 'released';
    case REJECTED = 'rejected';
    case CONTACTED = 'contacted';
    case POS_WANTED = 'pos_wanted';

    public function label(): string
    {
        return match ($this) {
            self::CREATED => "Joy qo'shildi",
            self::CONSENTED => "Restoran egasi rozi bo'ldi",
            self::DENIED => "Restoran egasi «Bu men emasman» dedi",
            self::SUBMITTED => 'Tekshirishga yuborildi',
            self::RETURNED => 'Ofis qaytardi',
            self::APPROVED => 'Ofis tasdiqladi',
            self::TEST_PASSED => "Sinov buyurtma o'tdi",
            self::OPENED => 'Restoran ochildi',
            self::MOVED => "Boshqa agentga o'tkazildi",
            self::RELEASED => "To'xtatildi",
            self::REJECTED => 'Ofis rad etdi',
            self::CONTACTED => "Restoran egasi bilan bog'lanildi",
            self::POS_WANTED => 'Kassa kerak deb belgilandi',
        };
    }
}
