import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { cx } from '@rizqim/ui';
import { groupPhone, phoneDigits } from '../../features/signin/words';
import { platform } from '../../platform';
import { NoAnswer, type Staff, type Work } from '../api';
import { isPhone, STEP_OF, stuck, type MissingKey } from '../drafts/draft';
import { edit, sendForChecking, useDrafts } from '../drafts/store';
import { Chip, Label, MainButton, Sheet, Sun, TextButton, TextField, ValueRow } from '../ui';
import { MISSING, nationalDigits, number, sum, sumDigits } from '../words';
import { StepScreen, type StepProps } from './StepScreen';

// The hours of most places. Who delivers and for how much is asked, never guessed; nothing of it is kept until something is chosen
const USUAL: Work = { delivery: false, pickup: false, delivery_fee: null, open: '09:00', close: '22:00', staff: null };

const SAY = {
  delivery: "Yetkazish narxini yozing. Bepul bo'lsa, 0 yozing.",
  hours: 'Ish vaqtini yozing.',
  staff: 'Buyurtma kimga kelishini belgilang.',
  tin: `${MISSING.tin}.`,
} as const;

const Way = ({ on, title, note, onClick }: { on: boolean; title: string; note: string; onClick: () => void }) => (
  <button type="button" aria-pressed={on} onClick={onClick} className={cx('flex-1 rounded-button border-2 p-3.5 text-left', on ? 'border-action bg-page' : 'border-transparent bg-soft')}>
    <b className="block text-item font-extrabold">{title}</b>
    <span className="block text-note leading-[1.36] text-fg-muted">{note}</span>
  </button>
);

const staffText = (staff: Staff | null): string | null => {
  if (!staff) return null;
  if (staff.self) return 'Restoran egasi';
  return staff.name?.trim() && isPhone(staff.phone ?? '') ? staff.name.trim() : null;
};

export function WorkStep({ draft, missing }: StepProps) {
  const navigate = useNavigate();
  const { uuid, fields } = draft;
  const work = fields.work ?? USUAL;
  const [open, setOpen] = useState<'fee' | 'hours' | 'staff' | 'tin' | null>(null);
  const [told, setTold] = useState(false);
  const [busy, setBusy] = useState(false);

  const set = (changes: Partial<Work>) => edit(uuid, { work: { ...work, ...changes } });
  const here = useRef(true);
  useEffect(() => {
    here.current = true;
    return () => {
      here.current = false;
    };
  }, []);

  // The hours shown are kept with the first thing chosen
  const wrong = (key: MissingKey) => told && missing.includes(key) && !(key === 'hours' && work.open && work.close);
  const unsaid = (Object.keys(SAY) as (keyof typeof SAY)[]).filter(wrong);
  const elsewhere = missing.filter((key) => STEP_OF[key] !== 4);
  const send = async () => {
    setTold(true);
    if (missing.length > 0) {
      platform.haptic('warning');
      return;
    }
    setBusy(true);
    try {
      const sent = await sendForChecking(uuid);
      // Another screen was opened meanwhile: the agent stays there
      if (!here.current) return;
      platform.haptic(sent ? 'success' : 'warning');
      if (sent) navigate(`/joylar/${uuid}/yuborildi`, { replace: true });
    } catch (error) {
      if (!here.current) return;
      // It waits on the phone and goes by itself; anything else the draft says on this screen
      if (error instanceof NoAnswer) navigate(`/joylar/${uuid}/yuborildi`, { replace: true });
      else {
        platform.haptic('error');
        const now = useDrafts.getState().drafts[uuid];
        const left = now && stuck(now);
        if (left && left.step !== 4) navigate(`/joylar/${uuid}/${left.step}`, { replace: true });
      }
    } finally {
      setBusy(false);
    }
  };

  const staff = staffText(work.staff);
  return (
    <StepScreen
      draft={draft}
      step={4}
      title="Ish tartibi"
      sub="Restoran egasidan so'rab belgilang."
      gap="gap-4.5"
      foot={<MainButton busy={busy} onClick={() => void send()}>Tekshirishga yuborish</MainButton>}
    >
      <section>
        <Label>Kim yetkazadi?</Label>
        <div className="flex flex-wrap gap-2">
          <Way on={work.delivery} title="O'zi yetkazadi" note="Kuryeri bor" onClick={() => set({ delivery: !work.delivery })} />
          <Way on={work.pickup} title="Olib ketish" note="Mijoz o'zi keladi" onClick={() => set({ pickup: !work.pickup })} />
        </div>
        {wrong('way') && <p role="alert" className="mt-1.5 text-note font-semibold text-danger">Kamida bittasini tanlang.</p>}
      </section>
      <div>
        {work.delivery && <ValueRow label="Yetkazish narxi" value={work.delivery_fee === null ? 'Yozing' : Number(work.delivery_fee) > 0 ? sum(work.delivery_fee) : 'Bepul'} wrong={wrong('delivery')} onClick={() => setOpen('fee')} />}
        <ValueRow label="Ish vaqti" value={work.open && work.close ? `${work.open} – ${work.close}` : 'Yozing'} wrong={wrong('hours')} onClick={() => setOpen('hours')} />
        <ValueRow label="Buyurtma kimga keladi?" value={staff ?? 'Tanlang'} wrong={wrong('staff') || wrong('staff_phone')} onClick={() => setOpen('staff')} />
        <ValueRow label="STIR (ixtiyoriy)" value={fields.tin || 'Yozilmagan'} wrong={wrong('tin')} onClick={() => setOpen('tin')} />
        {unsaid.length > 0 && <div role="alert" className="mt-2 text-note font-semibold text-danger">{unsaid.map((key) => <p key={key}>{SAY[key]}</p>)}</div>}
      </div>
      {told && elsewhere.length > 0 && (
        <Sun title="Yuborishdan oldin to'ldiring">
          <ul>
            {elsewhere.map((key) => (
              <li key={key} className="flex items-center gap-2">
                <span className="flex-1">{MISSING[key]}</span>
                <button type="button" onClick={() => navigate(`/joylar/${uuid}/${STEP_OF[key]}`, { replace: true })} className="min-h-11 font-bold underline">To'ldirish</button>
              </li>
            ))}
          </ul>
        </Sun>
      )}

      {open === 'fee' && (
        <Sheet title="Yetkazish narxi" onClose={() => setOpen(null)} foot={<MainButton onClick={() => setOpen(null)}>Tayyor</MainButton>}>
          <TextField data-first="" label="So'mda, bepul bo'lsa 0" inputMode="numeric" value={work.delivery_fee === null ? '' : number(work.delivery_fee)} onChange={({ target }) => set({ delivery_fee: sumDigits(target.value).slice(0, 6) || null })} />
        </Sheet>
      )}
      {open === 'hours' && (
        <Sheet title="Ish vaqti" onClose={() => setOpen(null)} foot={<MainButton onClick={() => setOpen(null)}>Tayyor</MainButton>}>
          <div className="grid grid-cols-2 gap-3">
            <TextField data-first="" type="time" label="Ochiladi" value={work.open ?? ''} onChange={({ target }) => set({ open: target.value || null })} />
            <TextField type="time" label="Yopiladi" value={work.close ?? ''} onChange={({ target }) => set({ close: target.value || null })} />
          </div>
        </Sheet>
      )}
      {open === 'staff' && (
        <Sheet title="Buyurtma kimga keladi?" onClose={() => setOpen(null)} foot={<MainButton onClick={() => setOpen(null)}>Tayyor</MainButton>}>
          <div className="flex flex-wrap gap-2">
            <Chip on={work.staff?.self === true} onClick={() => set({ staff: { self: true, name: work.staff?.name ?? null, phone: work.staff?.phone ?? null } })}>Restoran egasining o'zi</Chip>
            <Chip on={work.staff?.self === false} onClick={() => set({ staff: { self: false, name: work.staff?.name ?? null, phone: work.staff?.phone ?? null } })}>Xodim</Chip>
          </div>
          {work.staff?.self === false && (
            <>
              <TextField label="Xodimning ismi" placeholder="Masalan: Alisher, kassir" value={work.staff.name ?? ''} maxLength={120} autoCapitalize="words" onChange={({ target }) => set({ staff: { ...work.staff!, name: target.value || null } })} />
              <TextField
                label="Xodimning telefoni"
                prefix="+998"
                inputMode="tel"
                placeholder="90 123 45 67"
                value={groupPhone(nationalDigits(work.staff.phone))}
                wrong={told && !isPhone(work.staff.phone ?? '') ? "Raqamni to'liq yozing: 9 ta raqam." : missing.includes('staff_phone') ? MISSING.staff_phone : null}
                onChange={({ target }) => {
                  const digits = phoneDigits(target.value);
                  set({ staff: { ...work.staff!, phone: digits === '' ? null : `+998${digits}` } });
                }}
              />
            </>
          )}
        </Sheet>
      )}
      {open === 'tin' && (
        <Sheet title="STIR" onClose={() => setOpen(null)} foot={<MainButton onClick={() => setOpen(null)}>Tayyor</MainButton>}>
          <TextField data-first="" label="9 ta raqam, restoran egasidan so'rang" inputMode="numeric" value={fields.tin} wrong={fields.tin !== '' && fields.tin.length < 9 && told ? "STIR 9 ta raqamdan iborat bo'ladi." : null} onChange={({ target }) => edit(uuid, { tin: target.value.replace(/\D/g, '').slice(0, 9) })} />
          {fields.tin !== '' && <div><TextButton onClick={() => edit(uuid, { tin: '' })}>Tozalash</TextButton></div>}
        </Sheet>
      )}
    </StepScreen>
  );
}
