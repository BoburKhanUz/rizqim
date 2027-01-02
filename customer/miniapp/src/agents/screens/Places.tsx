import { useEffect, useRef, useState } from 'react';
import { sayRefusal, type Row } from '../api';
import { usePlaces } from '../data';
import { useDrafts } from '../drafts/store';
import { Chip, Failed, IconButton, ListRow, MainButton, Rows, Screen, Tag, TextField } from '../ui';
import { wayTo } from '../ways';
import { noteOf, pictureOf } from '../words';

type Part = 'all' | 'begun' | 'open';

const isBegun = ({ step }: Row) => step !== 'open' && step !== 'released';

const TagOf = ({ step, step_label }: Row) =>
  step === 'open' ? <Tag tone="good">Ishlayapti</Tag> : step === 'returned' ? <Tag tone="bad">Qaytarildi</Tag> : <Tag tone={step === 'released' ? 'quiet' : 'sun'}>{step === 'released' ? step_label : 'Boshlanmoqda'}</Tag>;

export function Places() {
  const [part, setPart] = useState<Part>('all');
  const [searching, setSearching] = useState(false);
  const [typed, setTyped] = useState('');
  const [q, setQ] = useState('');
  useEffect(() => {
    const timer = setTimeout(() => setQ(typed.trim()), 400);
    return () => clearTimeout(timer);
  }, [typed]);

  const { data, error, refetch, hasNextPage, isFetchingNextPage, fetchNextPage } = usePlaces(part === 'open' ? 'open' : null, q);
  const drafts = useDrafts((state) => state.drafts);
  const mine = part === 'open' ? [] : Object.values(drafts).filter((draft) => draft.version === null && draft.fields.name.toLowerCase().includes(q.toLowerCase()));
  const places = (data?.pages ?? []).flatMap((page) => page.places).filter((place) => (part === 'open' ? place.step === 'open' : part === 'begun' ? isBegun(place) : true));

  const end = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (!hasNextPage || isFetchingNextPage || !end.current || typeof IntersectionObserver === 'undefined') return;
    const watch = new IntersectionObserver(([entry]) => entry.isIntersecting && void fetchNextPage(), { rootMargin: '600px' });
    watch.observe(end.current);
    return () => watch.disconnect();
  }, [hasNextPage, isFetchingNextPage, fetchNextPage, places.length]);

  const counts = data?.pages[0].counts;
  const total = counts ? Object.values(counts).reduce((all, count) => all + count, 0) : null;
  const begun = counts && total !== null ? total - counts.open - counts.released : null;
  const count = (value: number | null | undefined) => (value === null || value === undefined ? '' : ` ${value}`);
  const nothing = data && places.length + mine.length === 0 && !hasNextPage;

  return (
    <Screen
      title="Joylarim"
      sub={counts && total! > 0 ? `${total} ta joy, ${counts.open} tasi ishlayapti` : undefined}
      side={<IconButton icon={searching ? 'close' : 'find'} label={searching ? 'Qidiruvni yopish' : 'Qidirish'} onClick={() => { setSearching(!searching); setTyped(''); }} />}
      foot={<MainButton icon="plus" to="/yangi">Yangi joy qo'shish</MainButton>}
    >
      {searching && <TextField label="Joyning nomi" autoFocus type="search" enterKeyHint="search" value={typed} onChange={({ target }) => setTyped(target.value)} />}
      <div className="-mx-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none]">
        <Chip on={part === 'all'} onClick={() => setPart('all')}>{`Hammasi${count(total)}`}</Chip>
        <Chip on={part === 'begun'} onClick={() => setPart('begun')}>{`Boshlanmoqda${count(begun)}`}</Chip>
        <Chip on={part === 'open'} onClick={() => setPart('open')}>{`Ishlayapti${count(counts?.open)}`}</Chip>
      </div>
      <div className="-mt-1.5">
        {mine.map(({ uuid, fields, submit }) => (
          <ListRow key={uuid} to={wayTo(uuid, null)} picture={pictureOf(fields.kind)} title={fields.name} note={submit ? 'Internet kelganda yuboriladi' : 'Telefonda saqlangan, davom ettiring'} side={<Tag tone="sun">Boshlanmoqda</Tag>} />
        ))}
        {places.map((place, index) => (
          <ListRow key={place.uuid} to={`/joylar/${place.uuid}`} picture={pictureOf(place.kind)} title={place.name} note={noteOf(place)} side={<TagOf {...place} />} last={index === places.length - 1} />
        ))}
        {!data && !error && <Rows />}
        {isFetchingNextPage && <Rows count={2} />}
        <div ref={end} />
      </div>
      {nothing && (
        <p role="status" className="px-3 pt-8 text-center text-item text-fg-muted">
          {q ? 'Bunday joy topilmadi. Nomini boshqacha yozib ko\'ring.' : part === 'open' ? "Hali ishlayotgan joy yo'q." : "Hali joy yo'q. Birinchi restoranni qo'shing."}
        </p>
      )}
      {error && !data && <Failed words={sayRefusal(error)} onRetry={() => void refetch()} />}
    </Screen>
  );
}
