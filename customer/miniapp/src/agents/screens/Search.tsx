import { useDeferredValue, useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { Spinner } from '@rizqim/ui';
import { call, type Similar } from '../api';
import { NAME_MAX } from '../drafts/draft';
import { notes, start } from '../drafts/store';
import { Icon } from '../icons';
import { useNet } from '../net';
import { useSpot } from '../position';
import { ListRow, MainButton, Screen, Tag, TextField } from '../ui';
import { dayText, pictureOf } from '../words';

const ASK_MS = 400;
const NAME = 'yangi-nom';

// Letters and digits, as the server counts them
const isLong = (name: string) => (name.match(/[\p{L}\p{N}]/gu) ?? []).length >= 3;

export function Search() {
  const navigate = useNavigate();
  const [name, setName] = useState(() => notes.read(NAME, ''));
  const [asked, setAsked] = useState(name);
  const [short, setShort] = useState(false);
  const spot = useDeferredValue(useSpot());
  const online = useNet((state) => state.online);

  useEffect(() => {
    const timer = setTimeout(() => setAsked(name), ASK_MS);
    return () => clearTimeout(timer);
  }, [name]);

  const wanted = asked.trim();
  const { data, isFetching } = useQuery({
    queryKey: ['similar', wanted, spot?.lat, spot?.lng],
    queryFn: ({ signal }) => call<{ places: Similar[] }>('GET', '/similar', { query: { name: wanted, lat: spot?.lat, lng: spot?.lng }, signal }),
    enabled: isLong(wanted),
    placeholderData: (before) => before,
  });
  const places = isLong(name) ? data?.places : undefined;

  const go = () => {
    if (name.trim() === '') return setShort(true);
    const uuid = start(name.trim());
    notes.write(NAME, '');
    navigate(`/joylar/${uuid}/1`, { replace: true });
  };

  return (
    <Screen title="Yangi joy" back="/" foot={<MainButton onClick={go}>{places?.length ? 'Boshqa joy, davom etish' : 'Davom etish'}</MainButton>}>
      <TextField
        label="Joyning nomi"
        placeholder="Masalan: Choyxona Nasiba"
        value={name}
        maxLength={NAME_MAX}
        autoFocus
        enterKeyHint="next"
        autoCapitalize="words"
        wrong={short ? 'Joyning nomini yozing.' : null}
        side={isFetching ? <Spinner className="size-5 text-fg-muted" /> : <Icon name="find" className="text-fg-muted" />}
        onChange={({ target }) => {
          setName(target.value);
          setShort(false);
          notes.write(NAME, target.value);
        }}
        onKeyDown={({ key }) => key === 'Enter' && go()}
      />
      {places && places.length > 0 && (
        <>
          <p className="text-note text-fg-muted">Shunga o'xshash joylar. Shu yerda bo'lsa, qayta qo'shilmaydi.</p>
          <div className="-mt-1">
            {places.map((place, index) => (
              <ListRow
                key={`${place.name}-${index}`}
                picture={pictureOf(null)}
                title={place.name}
                note={
                  <>
                    {place.badge === 'ulangan' ? "RIZQIM'da ishlayapti" : place.until ? `Boshqa agentda, ${dayText(place.until)}gacha band` : 'Boshqa agentda'}
                    {place.address && <span className="block truncate">{place.address}</span>}
                  </>
                }
                side={place.badge === 'ulangan' ? <Tag tone="good">Ulangan</Tag> : <Tag>Band</Tag>}
                last={index === places.length - 1}
              />
            ))}
          </div>
        </>
      )}
      {places?.length === 0 && <p role="status" className="text-note text-fg-muted">O'xshash joy topilmadi. Davom etishingiz mumkin.</p>}
      {!online && isLong(name) && <p className="text-note text-fg-muted">O'xshash joylar internet kelganda tekshiriladi. Davom etishingiz mumkin.</p>}
    </Screen>
  );
}
