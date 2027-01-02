import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CodeBoxes } from '../../features/signin/CodeBoxes';
import { useSecondsUntil } from '../../features/signin/useSecondsUntil';
import { CODE_LENGTH, codeTyped, groupPhone, phoneDigits } from '../../features/signin/words';
import { newIdempotencyKey } from '../../lib/idempotency';
import { platform } from '../../platform';
import { call, isReason, sayRefusal, type Refusal, type Place } from '../api';
import { queries, told } from '../data';
import { isAgreed, isPhone } from '../drafts/draft';
import { adopt, edit, keep, push, useDrafts } from '../drafts/store';
import { Icon } from '../icons';
import { useNet } from '../net';
import { MainButton, Sheet, SmallButton, TextButton, TextField } from '../ui';
import { nationalDigits, phoneText } from '../words';
import { StepScreen, type StepProps } from './StepScreen';

const clock = (seconds: number) => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
// One code pressed twice, or sent again after a lost answer, is one try
const keys = new Map<string, string>();
const keyOf = (code: string) => {
  if (!keys.has(code)) keys.set(code, newIdempotencyKey());
  return keys.get(code)!;
};

export function ConsentStep({ draft }: StepProps) {
  const navigate = useNavigate();
  const { uuid, fields, asked } = draft;
  const online = useNet((state) => state.online);
  const [busy, setBusy] = useState<'send' | 'sms' | 'confirm' | null>(null);
  const [wrong, setWrong] = useState<{ words: string; of: 'phone' | 'code' } | null>(null);
  const [changing, setChanging] = useState(false);
  const wait = useSecondsUntil(asked?.again ?? 0);

  const given = isAgreed(draft);
  const digits = nationalDigits(fields.owner_phone);
  const codeSent = asked !== undefined && asked.phone === fields.owner_phone;
  const code = codeSent ? asked.code : '';
  const on = () => navigate(`/joylar/${uuid}/3`, { replace: true });

  const setPhone = (typed: string) => {
    const next = phoneDigits(typed);
    setWrong(null);
    edit(uuid, { owner_phone: next === '' ? '' : `+998${next}` });
  };

  const say = (error: unknown, of: 'phone' | 'code') => {
    platform.haptic('error');
    const minutes = isReason(error, 'too_many_codes') ? Math.ceil(Number((error as Refusal).data.retry_in ?? 0) / 60) : 0;
    setWrong({ words: minutes > 0 && minutes <= 60 ? `${(error as Refusal).message.split('. ')[0]}. ${minutes} daqiqadan keyin qayta urinib ko'ring.` : sayRefusal(error), of });
    if (isReason(error, 'already_agreed', 'not_editable')) void queries.invalidateQueries({ queryKey: ['place', uuid] });
  };

  const send = async (channel: 'auto' | 'sms') => {
    if (!isPhone(fields.owner_phone)) return setWrong({ words: "Raqamni to'liq yozing: 9 ta raqam.", of: 'phone' });
    setBusy(channel === 'sms' ? 'sms' : 'send');
    setWrong(null);
    try {
      await push(uuid);
      if (useDrafts.getState().drafts[uuid]?.version === null) {
        setWrong({ words: 'Avval 1-qadamda joyning turini tanlang.', of: 'phone' });
        return;
      }
      const { resend_in } = await call<{ sent: boolean; resend_in: number }>('POST', `/places/${uuid}/consent/send`, { body: { channel } });
      keep(uuid, { asked: { phone: fields.owner_phone, at: Date.now(), again: Date.now() + resend_in * 1000, code: '' } });
      platform.haptic('success');
    } catch (error) {
      const again = isReason(error, 'too_many_codes') ? Number((error as Refusal).data.retry_in ?? 0) : 0;
      if (codeSent && again > 0) keep(uuid, { asked: { ...asked, again: Date.now() + again * 1000 } });
      say(error, codeSent ? 'code' : 'phone');
    } finally {
      setBusy(null);
    }
  };

  const agree = async () => {
    if (!codeSent) return;
    if (code.length < CODE_LENGTH) return setWrong({ words: `Kod ${CODE_LENGTH} ta raqamdan iborat. Hammasini yozing.`, of: 'code' });
    setBusy('confirm');
    setWrong(null);
    try {
      const agreed = await call<Place>('POST', `/places/${uuid}/consent`, { body: { code }, key: keyOf(`${uuid}:${asked.at}:${code}`) });
      adopt(agreed);
      told(agreed);
      keep(uuid, { asked: undefined });
      platform.haptic('success');
      on();
    } catch (error) {
      if (isReason(error, 'code_invalid', 'code_expired')) keep(uuid, { asked: { ...asked, code: '' } });
      say(error, 'code');
    } finally {
      setBusy(null);
    }
  };

  if (given) {
    return (
      <StepScreen draft={draft} step={2} title="Restoran egasining roziligi" sub="Restoran egasi RIZQIM'ga ulanishga rozi." gap="gap-3.5" foot={<MainButton onClick={on}>Davom etish</MainButton>}>
        <div role="status" className="flex items-center gap-3 rounded-button bg-success-soft p-3.5 text-success-soft-fg">
          <Icon name="ok" width={3} />
          <b className="text-item font-bold">Rozilik olindi</b>
        </div>
        <PhoneCard phone={fields.owner_phone} onChange={() => setChanging(true)} />
        {changing && (
          <Sheet title="Raqam o'zgarsinmi?" onClose={() => setChanging(false)}>
            <p className="text-item text-fg-muted">Rozilik shu raqam bilan olingan. Raqam o'zgarsa, restoran egasidan yangi kod so'raladi.</p>
            <div className="flex gap-2 pb-[calc(var(--rz-inset-bottom)+16px)]">
              <SmallButton soft grow onClick={() => setChanging(false)}>Qolsin</SmallButton>
              <SmallButton grow onClick={() => { setChanging(false); setPhone(''); }}>O'zgartirish</SmallButton>
            </div>
          </Sheet>
        )}
      </StepScreen>
    );
  }

  const later = <div className="text-center"><TextButton onClick={on}>{online ? "Rozilikni keyin olaman, menyuga o'tish" : "Internet kelguncha menyuni to'ldirish"}</TextButton></div>;
  if (codeSent) {
    return (
      <StepScreen draft={draft} step={2} title="Restoran egasining roziligi" sub="Telefoniga kod bordi. Aytgan kodini yozing." gap="gap-3.5" foot={<MainButton busy={busy === 'confirm'} onClick={() => void agree()}>Tasdiqlash</MainButton>}>
        <PhoneCard phone={fields.owner_phone} onChange={() => keep(uuid, { asked: undefined })} />
        <div className="[--color-ink:var(--color-action)]">
          <CodeBoxes
            value={code}
            aria-label={`${CODE_LENGTH} xonali kod`}
            aria-invalid={wrong?.of === 'code' || undefined}
            autoFocus
            autoComplete="off"
            onChange={({ target }) => {
              setWrong(null);
              keep(uuid, { asked: { ...asked, code: codeTyped(target.value, code) } });
            }}
            onKeyDown={({ key }) => key === 'Enter' && void agree()}
          />
        </div>
        {wrong && <p role="alert" className="text-note font-semibold text-danger">{wrong.words}</p>}
        <div className="flex items-center justify-between gap-3 text-note text-fg-muted">
          <span>Kod kelmadimi?</span>
          <button type="button" disabled={wait > 0 || busy !== null} onClick={() => void send('sms')} className="min-h-11 font-bold text-fg underline disabled:text-fg-muted disabled:no-underline">
            {wait > 0 ? `SMS yuborish ${clock(wait)}` : 'SMS yuborish'}
          </button>
        </div>
        {later}
      </StepScreen>
    );
  }
  return (
    <StepScreen draft={draft} step={2} title="Restoran egasining roziligi" sub="Telefoniga kod boradi, u kodni sizga aytadi." gap="gap-3.5" foot={<MainButton busy={busy === 'send'} disabled={!online} onClick={() => void send('auto')}>{online ? 'Kod yuborish' : 'Kod uchun internet kerak'}</MainButton>}>
      <TextField
        label="Restoran egasining telefoni"
        prefix="+998"
        inputMode="tel"
        autoComplete="off"
        placeholder="90 123 45 67"
        value={groupPhone(digits)}
        wrong={wrong?.words}
        onChange={({ target }) => setPhone(target.value)}
        onKeyDown={({ key }) => key === 'Enter' && void send('auto')}
      />
      {later}
    </StepScreen>
  );
}

const PhoneCard = ({ phone, onChange }: { phone: string; onChange: () => void }) => (
  <div className="flex flex-wrap items-center gap-x-3 rounded-field bg-soft px-3.5 py-3">
    <span className="flex-1 whitespace-nowrap text-press font-extrabold">{phoneText(phone)}</span>
    <TextButton onClick={onChange}>O'zgartirish</TextButton>
  </div>
);
