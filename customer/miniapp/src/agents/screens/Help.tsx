import { useState, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { cx } from '@rizqim/ui';
import { platform } from '../../platform';
import { notes } from '../drafts/store';
import { Icon, type IconName } from '../icons';
import { useMe } from '../session';
import { IconButton, MainButton, Part, Screen } from '../ui';
import { number, percent, sum } from '../words';

const NIGHT = 'rounded-photo border border-night-line bg-night text-on-night';

const Big = ({ to, icon, title, note, look }: { to: string; icon: IconName; title: string; note: string; look: string }) => (
  <Link to={to} className={cx('flex min-h-37 flex-1 flex-col rounded-photo p-4', look)}>
    <Icon name={icon} size={26} />
    <b className="mt-auto pt-2 text-press leading-[1.29] font-extrabold">{title}</b>
    <span className="mt-1 text-note leading-[1.36]">{note}</span>
  </Link>
);

/** A question with its answer in a few words; the whole of it opens under it. */
const Question = ({ title, note, children, last }: { title: string; note: string; children: ReactNode; last?: boolean }) => (
  <details className={cx('group', !last && 'border-b border-line')}>
    <summary className="flex cursor-pointer list-none items-center gap-3 py-3 [&::-webkit-details-marker]:hidden">
      <span className="min-w-0 flex-1">
        <b className="block text-item font-bold">{title}</b>
        <span className="block text-note leading-[1.36] text-fg-muted">{note}</span>
      </span>
      <Icon name="right" size={20} className="text-fg-muted transition-transform group-open:rotate-90" />
    </summary>
    <p className="pr-8 pb-3.5 text-lead text-fg-muted">{children}</p>
  </details>
);

/** What the office left as its contact, as something to press; null: nothing to press. */
const contactUrl = (contact: string | null): string | null => {
  const text = contact?.trim() ?? '';
  if (/^@\w{4,}$/.test(text)) return `https://t.me/${text.slice(1)}`;
  if (/^https:\/\//.test(text)) return text;
  return null;
};

export function Help() {
  const { texts } = useMe();
  const url = contactUrl(texts.office_contact);
  const phone = texts.office_contact?.replace(/[^\d+]/g, '');
  const foot = url ? (
    <MainButton icon="message" onClick={() => platform.openExternal(url)}>RIZQIM boshlig'iga yozish</MainButton>
  ) : phone && /^\+?\d{9,}$/.test(phone) ? (
    <MainButton icon="phone" href={`tel:${phone}`}>RIZQIM boshlig'iga qo'ng'iroq</MainButton>
  ) : undefined;
  return (
    <Screen title="Yordam" foot={foot}>
      <div className="flex flex-wrap gap-2.5">
        <Big to="/yordam/gap" icon="message" title="Nima deyish kerak" note="1 daqiqalik gap va javoblar" look={NIGHT} />
        <Big to="/yordam/hisob" icon="sum" title="Hisoblab ko'rsatish" note="Restoran egasi bilan birga" look="bg-sun text-on-sun" />
      </div>
      <Part title="Ko'p so'raladi" />
      <div className="-mt-1.5">
        {texts.pay_text && <Question title="Haqim qachon yoziladi?" note="Ofis yozgan tartib">{texts.pay_text}</Question>}
        <Question title="Joy boshqa agentda ekan" note="Muddatida ulanmasa, bo'shaydi">Bitta joyni bitta agent ulaydi. Muddatida ulanmasa, joy bo'shaydi va uni siz ulashingiz mumkin bo'ladi.</Question>
        <Question title="Restoran egasiga kod bormadi" note="SMS orqali qayta yuboring">Raqamni tekshiring, keyin "SMS yuborish"ni bosing. Baribir kelmasa, bizga yozing.</Question>
        <Question title="Restoran egasi pul berdi" note="Olmang, darhol bizga yozing">RIZQIM ulash uchun restorandan pul olmaydi. Pulni qaytaring va shu kuniyoq bizga yozing.</Question>
        <Question title="Internet yo'q bo'lsa-chi?" note="Yozavering, o'zi yuboriladi" last>Yozganlaringiz telefonda saqlanadi va internet kelganda o'zi yuboriladi. Faqat kod olish, sinov buyurtma va joyni ochish uchun internet kerak.</Question>
      </div>
    </Screen>
  );
}

const Answer = ({ to, children }: { to: string; children: ReactNode }) => (
  <section className="rounded-button bg-soft p-3.5">
    <h3 className="text-item font-extrabold">{to}</h3>
    <p className="mt-1 text-lead text-fg/80">{children}</p>
  </section>
);

export function Pitch() {
  const { commission } = useMe();
  const own = percent(commission.own_delivery);
  return (
    <Screen title="Nima deyish kerak" back="/yordam" gap="gap-2.5" foot={<MainButton icon="sum" to="/yordam/hisob">Hisoblab ko'rsatish</MainButton>}>
      <section className={cx(NIGHT, 'px-4.5 py-4')}>
        <h2 className="text-note text-night-muted">1 daqiqalik gap</h2>
        <p className="mt-2 text-press leading-[1.53] font-semibold">
          Assalomu alaykum, men RIZQIM'danman. Mijozlar Telegram orqali taom buyurtma qiladi, buyurtma to'g'ri sizning telefoningizga tushadi. Ulanish bepul. Buyurtma bo'lsa, taom narxidan {own} olamiz, bo'lmasa hech narsa to'lamaysiz. Menyuni o'zim kiritib beraman.
        </p>
      </section>
      <Part title="E'tirozga javob" />
      <Answer to={`${own} ko'p-ku`}>Buyurtma bo'lmasa, to'lov ham yo'q. Yetkazish pulidan komissiya olinmaydi.</Answer>
      <Answer to="Kuryerim yo'q">Olib ketishni yoqamiz: mijoz o'zi kelib oladi.</Answer>
      <Answer to="Telefon bilan ishlolmayman">Bitta tugma: Qabul qilish. Xodimingizga o'zim o'rgataman.</Answer>
      <Answer to="O'ylab ko'raman">Mayli, qachon kelay? Kelishgan kuningizda yana boring.</Answer>
    </Screen>
  );
}

const DAYS = 30;
const PER_DAY_MAX = 500;
const CHECK_STEP = 5_000;
const CHECK_MAX = 2_000_000;

function Counter({ label, value, words, step, max, onChange }: { label: string; value: number; words: string; step: number; max: number; onChange: (value: number) => void }) {
  return (
    <section role="group" aria-label={label} className="rounded-button bg-soft p-3.5 text-center">
      <p className="text-note text-fg-muted">{label}</p>
      <div className="mt-1.5 flex items-center gap-3 [&>button]:size-14 [&>button]:shrink-0 [&>button]:bg-ink [&>button]:text-on-ink [&>button]:disabled:opacity-40 [&_svg]:stroke-[2.6]">
        <IconButton icon="minus" label={`${label}: kamaytirish`} disabled={value <= 0} onClick={() => onChange(Math.max(0, value - step))} />
        <p role="status" className="min-w-0 flex-1 text-[26px] leading-8 font-extrabold break-words">{words}</p>
        <IconButton icon="plus" label={`${label}: ko'paytirish`} disabled={value >= max} onClick={() => onChange(Math.min(max, value + step))} />
      </div>
    </section>
  );
}

/** Counted with the restaurant's owner: their own numbers, the server's commission. */
export function Sum() {
  const { commission } = useMe();
  const [typed, setTyped] = useState(() => notes.read('hisob', { orders: 0, check: 0 }));
  const change = (next: typeof typed) => {
    setTyped(next);
    notes.write('hisob', next);
  };
  const all = typed.orders * typed.check * DAYS;
  const fee = Math.round((all * Number(commission.own_delivery)) / 100);
  return (
    <Screen title="Hisoblab ko'ramiz" back="/yordam" foot={<MainButton to="/yangi">Restoranni ulash</MainButton>}>
      <Counter label="Kuniga nechta buyurtma" value={typed.orders} words={number(typed.orders)} step={1} max={PER_DAY_MAX} onChange={(orders) => change({ ...typed, orders })} />
      <Counter label="Bitta buyurtma o'rtacha" value={typed.check} words={sum(typed.check)} step={CHECK_STEP} max={CHECK_MAX} onChange={(check) => change({ ...typed, check })} />
      <section className={cx(NIGHT, 'p-5')}>
        <p className="text-lead text-night-muted">Sizga bir oyda qoladi</p>
        <p role="status" className="mt-1 text-[34px] leading-10.5 font-extrabold tracking-[-0.6px] break-words">{sum(all - fee)}</p>
        <dl className="mt-4 space-y-2.5 border-t border-on-night/20 pt-3.5 text-item">
          {[['Oylik savdo', sum(all)], [`RIZQIM ${percent(commission.own_delivery)}`, sum(fee)], ['Ulanish', 'Bepul']].map(([name, value]) => (
            <div key={name} className="flex gap-3">
              <dt className="flex-1 text-night-muted">{name}</dt>
              <dd className="font-bold">{value}</dd>
            </div>
          ))}
        </dl>
      </section>
      <p className="text-note text-fg-muted">Bu hisob-kitob, va'da emas. Masalliq va xodim xarajati kirmagan.</p>
    </Screen>
  );
}
