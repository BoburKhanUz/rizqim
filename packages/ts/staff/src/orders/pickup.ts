import type { Language } from '../i18n/localize';

// A pickup for later (the module scheduled_pickup): when the customer comes and when to start cooking, in words, for every
// staff screen: the panel's board and the Mini App. The server sends the times (ScheduledPickup::present).

export interface PickupForLater {
  pickup_at: string;
  kitchen_fire_at: string | null;
  kitchen_fired_at: string | null;
  // The kitchen's time has not come
  waiting: boolean;
  // The pickup time on the store's clock, "30.12 17:00"
  local_time: string;
}

export interface PickupWords {
  // "Bugun 17:00 ga"
  forTime: string;
  // "Tayyorlashni 16:30 da boshlang"; null: it is time, or nobody has to cook it any more
  cook: string | null;
}

const ZONE = 'Asia/Tashkent';
const TO_COOK: readonly string[] = ['new', 'accepted'];

// "30.12 17:00" of an instant, as the server writes `local_time`
function localTime(at: number): string {
  const parts = new Intl.DateTimeFormat('en-GB', { timeZone: ZONE, day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(at);
  const part = (type: string) => parts.find((item) => item.type === type)?.value ?? '';
  return `${part('day')}.${part('month')} ${part('hour')}:${part('minute')}`;
}

const DAYS = {
  uz: { today: 'Bugun', tomorrow: 'Ertaga' },
  ru: { today: 'На сегодня,', tomorrow: 'На завтра,' },
  en: { today: 'For today,', tomorrow: 'For tomorrow,' },
} as const;

export function pickupForLaterWords(order: { status: string; pickup?: PickupForLater | null }, language: Language, now: number): PickupWords | null {
  const pickup = order.pickup;
  if (!pickup) return null;
  const today = localTime(now).slice(0, 5);
  const [day, time] = pickup.local_time.split(' ');
  const word = day === today ? DAYS[language].today : day === localTime(now + 86_400_000).slice(0, 5) ? DAYS[language].tomorrow : null;
  const when = word !== null ? `${word} ${time}` : { uz: `${day}, ${time}`, ru: `На ${day}, ${time}`, en: `For ${day}, ${time}` }[language];

  const fire = pickup.kitchen_fired_at === null && TO_COOK.includes(order.status) ? Date.parse(pickup.kitchen_fire_at ?? '') : NaN;
  let cook: string | null = null;
  if (fire > now) {
    const [fireDay, fireTime] = localTime(fire).split(' ');
    const at = fireDay === today ? fireTime : `${fireDay}, ${fireTime}`;
    cook = { uz: `Tayyorlashni ${at} da boshlang`, ru: `Начните готовить: ${at}`, en: `Start cooking at ${at}` }[language];
  }
  return { forTime: language === 'uz' ? `${when} ga` : when, cook };
}
