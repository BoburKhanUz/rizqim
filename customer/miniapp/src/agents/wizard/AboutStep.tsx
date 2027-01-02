import { useEffect, useRef, useState, type ChangeEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { cx, Spinner } from '@rizqim/ui';
import LazyMapPicker from '../../components/map/LazyMapPicker';
import { platform } from '../../platform';
import { call } from '../api';
import { usePicture } from '../data';
import { NAME_MAX, STEP_OF, type MissingKey } from '../drafts/draft';
import { drop, edit, takePhoto, useDrafts, usePhoto } from '../drafts/store';
import { Icon } from '../icons';
import { whereAmI, whyNot, type Spot } from '../position';
import { useMe } from '../session';
import { Chip, Label, MainButton, SelectField, Sheet, SmallButton, TextButton, TextField } from '../ui';
import { FIRST_KINDS, MISSING } from '../words';
import { StepScreen, type StepProps } from './StepScreen';

interface Found {
  address: string;
  district: string | null;
}

// The server takes no more, metres
const ACCURACY_MAX = 100_000;

const plain = (name: string) => name.toLowerCase().replace(/tumani|район|district|[^\p{L}]/gu, '');

/** The pin, and what the map knows of the place under it. */
function usePin(uuid: string) {
  const me = useMe();
  // What the map wrote into the address: a newer one may take its place, the agent's own words stay
  const written = useRef('');
  const [finding, setFinding] = useState(false);
  const [trouble, setTrouble] = useState<string | null>(null);

  const put = async (spot: Spot, seen: Spot | null) => {
    const accuracy = seen?.accuracy === undefined ? null : Math.min(Math.round(seen.accuracy), ACCURACY_MAX);
    edit(uuid, { point: { lat: spot.lat, lng: spot.lng, seen_lat: seen?.lat ?? null, seen_lng: seen?.lng ?? null, seen_accuracy_m: accuracy } });
    const found = await call<Found>('GET', '/geocode/reverse', { query: { lat: spot.lat, lng: spot.lng } }).catch(() => null);
    const fields = useDrafts.getState().drafts[uuid]?.fields;
    if (!found || !fields) return;
    if (fields.address === '' || fields.address === written.current) {
      written.current = found.address;
      edit(uuid, { address: found.address });
    }
    const district = found.district ? me.districts.find(({ name }) => plain(name) === plain(found.district!)) : undefined;
    if (fields.district_id === null && district) edit(uuid, { district_id: district.id });
  };

  return {
    finding,
    trouble,
    pick: async (spot: Spot) => put(spot, await whereAmI().catch(() => null)),
    here: async () => {
      setFinding(true);
      setTrouble(null);
      try {
        const spot = await whereAmI();
        await put(spot, spot);
      } catch (error) {
        setTrouble(whyNot(error));
      } finally {
        setFinding(false);
      }
    },
  };
}

export function AboutStep({ draft, missing }: StepProps) {
  const navigate = useNavigate();
  const me = useMe();
  const { uuid, fields, place } = draft;
  const pin = usePin(uuid);
  const [editing, setEditing] = useState(false);
  const [leaving, setLeaving] = useState(false);
  const [told, setTold] = useState(false);
  const [more, setMore] = useState(() => fields.kind !== null && !FIRST_KINDS.some(([key]) => key === fields.kind));

  const begin = useRef(() => {
    if (fields.district_id === null && me.district) edit(uuid, { district_id: me.district.id });
    if (fields.point === null) void pin.here();
  });
  useEffect(() => begin.current(), []);

  const wrong = (key: MissingKey) => (told && missing.includes(key) ? MISSING[key] : null);
  const left = missing.filter((key) => STEP_OF[key] === 1);
  const cannot = fields.kind === null || fields.name.trim() === '';
  const go = () => {
    if (left.length > 0 && (!told || cannot)) {
      setTold(true);
      platform.haptic('warning');
      return;
    }
    navigate(`/joylar/${uuid}/2`, { replace: true });
  };

  const rest = me.kinds.filter(({ key }) => !FIRST_KINDS.some(([first]) => first === key));
  return (
    <StepScreen
      draft={draft}
      step={1}
      title="Joy haqida"
      sub="Joyning oldida turib belgilang."
      gap="gap-4.5"
      foot={<MainButton onClick={go}>{told && left.length > 0 && !cannot ? "Keyin to'ldiraman, davom etish" : 'Davom etish'}</MainButton>}
    >
      <section>
        <Label>Turi</Label>
        <div className="flex flex-wrap gap-2">
          {FIRST_KINDS.map(([key, label]) => (
            <Chip key={key} on={fields.kind === key} onClick={() => edit(uuid, { kind: key })}>{label}</Chip>
          ))}
          <Chip on={more} aria-expanded={more} onClick={() => setMore(!more)}>Boshqa</Chip>
        </div>
        {more && (
          <div className="mt-2 flex flex-wrap gap-2">
            {rest.map(({ key, label }) => (
              <Chip key={key} on={fields.kind === key} onClick={() => edit(uuid, { kind: key })}>{key === 'other' ? 'Boshqa tur' : label}</Chip>
            ))}
          </div>
        )}
        {wrong('kind') && <p role="alert" className="mt-2 text-note font-semibold text-danger">Joyning turini tanlang.</p>}
      </section>

      <section>
        <Label>Joylashuvi</Label>
        <div className={cx('overflow-hidden rounded-button border', wrong('point') || wrong('address') ? 'border-danger' : 'border-line')}>
          <div className="relative h-37.5 bg-soft">
            {fields.point ? (
              <>
                <div inert className="[&_.leaflet-control-zoom]:hidden [&_.rounded-photo]:rounded-none">
                  <LazyMapPicker position={fields.point} onPick={() => {}} height={150} />
                </div>
                <button type="button" aria-label="Xaritada joyini o'zgartirish" onClick={() => setEditing(true)} className="absolute inset-0 z-[1]" />
              </>
            ) : (
              <div role="status" className="flex size-full flex-col items-center justify-center gap-3 px-4 text-center text-note text-fg-muted">
                {pin.finding ? <><Spinner className="size-5" /> Joylashuvingiz aniqlanmoqda</> : <>{pin.trouble ?? 'Joy xaritada belgilanmagan.'}<SmallButton onClick={() => setEditing(true)}>Xaritada belgilash</SmallButton></>}
              </div>
            )}
          </div>
          <div className="flex items-center gap-2.5 px-3.5 py-3">
            <Icon name="pin" size={20} className={fields.point ? 'text-success' : 'text-fg-muted'} />
            <span className={cx('min-w-0 flex-1 text-lead break-words', fields.address ? 'font-bold' : 'text-fg-muted')}>{fields.address || "Manzil yozilmagan"}</span>
            <TextButton onClick={() => setEditing(true)}>{fields.address ? "O'zgartirish" : 'Yozish'}</TextButton>
          </div>
        </div>
        {(wrong('point') || wrong('address')) && <p role="alert" className="mt-1.5 text-note font-semibold text-danger">{fields.point ? 'Manzilni yozing.' : 'Joyni xaritada belgilang.'}</p>}
      </section>

      <Outside uuid={uuid} at={place?.photo_at ?? null} wrong={wrong('photo') !== null} />

      <SelectField
        label="Tuman"
        value={fields.district_id ?? ''}
        wrong={wrong('district') && 'Tumanni tanlang.'}
        onChange={({ target }) => edit(uuid, { district_id: target.value === '' ? null : Number(target.value) })}
      >
        <option value="">Tanlang</option>
        {me.districts.map(({ id, name }) => <option key={id} value={id}>{name}</option>)}
      </SelectField>
      <TextField label="Restoran egasining ismi" placeholder="Masalan: Karim aka" value={fields.owner_name} maxLength={120} autoCapitalize="words" onChange={({ target }) => edit(uuid, { owner_name: target.value })} />
      <TextField label="Joyning nomi" value={fields.name} maxLength={NAME_MAX} wrong={wrong('name') && 'Joyning nomini yozing.'} onChange={({ target }) => edit(uuid, { name: target.value })} />
      {draft.version === null && <div className="text-center"><TextButton onClick={() => setLeaving(true)}>Bu joydan voz kechish</TextButton></div>}

      {leaving && (
        <Sheet title="Joydan voz kechasizmi?" onClose={() => setLeaving(false)}>
          <p className="text-item text-fg-muted">Yozganlaringiz telefondan o'chadi.</p>
          <div className="flex gap-2 pb-[calc(var(--rz-inset-bottom)+16px)]">
            <SmallButton soft grow onClick={() => setLeaving(false)}>Qolsin</SmallButton>
            <SmallButton grow onClick={() => { navigate('/', { replace: true }); drop(uuid); }}>Voz kechish</SmallButton>
          </div>
        </Sheet>
      )}
      {editing && (
        <Sheet title="Joylashuvi" onClose={() => setEditing(false)} foot={<MainButton onClick={() => setEditing(false)}>Tayyor</MainButton>}>
          <div className="shrink-0">
            <LazyMapPicker position={fields.point} onPick={(spot) => void pin.pick(spot)} height="min(300px, 34dvh)" />
          </div>
          <div className="flex items-center gap-3">
            <p className="flex-1 text-note text-fg-muted">{pin.trouble ?? "Joyni belgilash uchun xaritani bosing."}</p>
            <SmallButton soft icon="pin" busy={pin.finding} onClick={() => void pin.here()}>Shu yerdaman</SmallButton>
          </div>
          <TextField label="Manzil" placeholder="Ko'cha, uy" value={fields.address} maxLength={255} onChange={({ target }) => edit(uuid, { address: target.value })} />
        </Sheet>
      )}
    </StepScreen>
  );
}

function Outside({ uuid, at, wrong }: { uuid: string; at: string | null; wrong: boolean }) {
  const photo = usePhoto(uuid, 'outside');
  const stored = usePicture(uuid, 'outside', photo?.url ? null : at);
  const url = photo?.url || stored.data;
  const [busy, setBusy] = useState(false);
  const input = useRef<HTMLInputElement>(null);
  const onFile = async ({ target }: ChangeEvent<HTMLInputElement>) => {
    const file = target.files?.[0];
    target.value = '';
    if (!file) return;
    setBusy(true);
    await takePhoto(uuid, 'outside', file);
    setBusy(false);
  };
  return (
    <section>
      <Label>Tashqi ko'rinishi</Label>
      <input ref={input} type="file" accept="image/*" capture="environment" aria-label="Tashqi ko'rinishi rasmi" onChange={(event) => void onFile(event)} className="hidden" />
      {url || at ? (
        <div className="overflow-hidden rounded-button border border-line">
          {url ? <img src={url} alt="Joyning tashqi ko'rinishi" className="h-44 w-full object-cover" /> : <div className="h-44 w-full animate-pulse bg-soft" />}
          <div className="flex items-center gap-2.5 px-3.5 py-2">
            <span className="flex-1 text-note text-fg-muted">{photo?.waiting ? 'Telefonda saqlandi, yuborilmoqda' : 'Rasm yuborildi'}</span>
            <TextButton disabled={busy} onClick={() => input.current?.click()}>Qayta olish</TextButton>
          </div>
        </div>
      ) : (
        <button type="button" disabled={busy} onClick={() => input.current?.click()} className={cx('flex min-h-21 w-full items-center justify-center gap-2.5 rounded-button border-2 border-dashed text-item font-bold', wrong ? 'border-danger' : 'border-edge')}>
          {busy ? <Spinner className="size-5" /> : <Icon name="camera" size={24} />}
          Rasmga olish
        </button>
      )}
      {(photo?.refused || wrong) && <p role="alert" className="mt-1.5 text-note font-semibold text-danger">{photo?.refused ?? "Ko'chadan ko'rinishini suratga oling."}</p>}
    </section>
  );
}
