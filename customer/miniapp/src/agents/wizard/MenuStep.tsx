import { useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { cx } from '@rizqim/ui';
import { newIdempotencyKey } from '../../lib/idempotency';
import type { Dish } from '../api';
import type { DishInput } from '../drafts/draft';
import { edit, keep, notes } from '../drafts/store';
import { useMe } from '../session';
import { Chip, Label, MainButton, Sheet, SmallButton, TextButton, TextField } from '../ui';
import { number, sum, sumDigits } from '../words';
import { StepScreen, type StepProps } from './StepScreen';

// The server takes no more
const MENU_MAX = 300;
const SHOWN = 8;
const CATEGORY = 'taom-turi';

const wanting = (dish: Dish) => dish.price === null || dish.category_id === null;

export function MenuStep({ draft }: StepProps) {
  const navigate = useNavigate();
  const me = useMe();
  const { uuid, fields, dish } = draft;
  const { menu } = fields;
  const [all, setAll] = useState(false);
  const min = me.texts.min_dishes;

  const blank = (): DishInput => ({ key: null, name: '', price: '', category_id: notes.read<number | null>(CATEGORY, null) });
  const open = (it?: Dish) =>
    keep(uuid, { dish: it ? { key: it.key, name: it.name, price: it.price === null ? '' : String(Math.round(Number(it.price))), category_id: it.category_id } : blank() });

  /** What is on the sheet goes into the menu; without a name there is nothing to keep. */
  const save = (): boolean => {
    const name = dish?.name.trim();
    if (!dish || !name) return false;
    const mine: Dish = { key: dish.key ?? newIdempotencyKey(), name, price: dish.price === '' ? null : dish.price, category_id: dish.category_id };
    edit(uuid, { menu: menu.some(({ key }) => key === mine.key) ? menu.map((it) => (it.key === mine.key ? mine : it)) : [...menu, mine] });
    if (dish.category_id !== null) notes.write(CATEGORY, dish.category_id);
    return true;
  };
  const close = () => {
    save();
    keep(uuid, { dish: undefined });
  };

  const bad = menu.filter(wanting);
  const good = menu.filter((it) => !wanting(it));
  const shown = all ? good : good.slice(0, Math.max(SHOWN - bad.length, 3));
  const hidden = good.length - shown.length;
  const sub = [min !== null && menu.length < min && `Kamida ${min} ta kerak.`, bad.length > 0 && "Sariq qatorni to'g'rilang."].filter(Boolean).join(' ');

  return (
    <StepScreen
      draft={draft}
      step={3}
      title={menu.length === 0 ? 'Birinchi taomni yozing' : `Menyuda ${menu.length} ta taom`}
      sub={sub || (menu.length === 0 ? "Nomi, narxi va turini yozasiz." : "Taomni o'zgartirish uchun ustini bosing.")}
      foot={<MainButton onClick={() => navigate(`/joylar/${uuid}/4`, { replace: true })}>Davom etish</MainButton>}
    >
      <div className="flex">
        <SmallButton icon="plus" grow disabled={menu.length >= MENU_MAX} onClick={() => open()}>Taom yozish</SmallButton>
      </div>
      {menu.length > 0 && (
        <div>
          {bad.map((it) => (
            <div key={it.key} className="my-1.5 flex min-h-17 items-center gap-3 rounded-button bg-sun py-2.5 pr-2.5 pl-3.5 text-on-sun">
              <span className="min-w-0 flex-1 text-item leading-[1.31] font-bold break-words">
                {it.name}
                <span className="block text-note font-semibold">{it.price === null ? 'Narxi yozilmagan' : 'Turi tanlanmagan'}</span>
              </span>
              <SmallButton onClick={() => open(it)}>{it.price === null ? 'Narx yozish' : 'Turini tanlash'}</SmallButton>
            </div>
          ))}
          {shown.map((it, place) => (
            <button key={it.key} type="button" onClick={() => open(it)} className={cx('flex min-h-13.25 w-full items-center gap-3 py-2 text-left', (place < shown.length - 1 || hidden > 0) && 'border-b border-line')}>
              <span className="min-w-0 flex-1 text-item leading-[1.31] font-bold break-words">{it.name}</span>
              <b className="text-item font-bold">{sum(it.price)}</b>
            </button>
          ))}
          {hidden > 0 && (
            <div className="mt-1 flex">
              <SmallButton soft grow onClick={() => setAll(true)}>{`Yana ${hidden} ta taom`}</SmallButton>
            </div>
          )}
        </div>
      )}
      {dish && (
        <DishSheet
          key={dish.key ?? 'new'}
          dish={dish}
          categories={me.categories}
          onChange={(changes) => keep(uuid, { dish: { ...dish, ...changes } })}
          onClose={close}
          onNext={() => {
            if (!save()) return false;
            keep(uuid, { dish: dish.key === null ? { ...blank(), category_id: dish.category_id } : undefined });
            return true;
          }}
          onDelete={
            dish.key === null
              ? undefined
              : () => {
                  edit(uuid, { menu: menu.filter((it) => it.key !== dish.key) });
                  keep(uuid, { dish: undefined });
                }
          }
        />
      )}
    </StepScreen>
  );
}

interface DishSheetProps {
  dish: DishInput;
  categories: { id: number; name: string }[];
  onChange: (changes: Partial<DishInput>) => void;
  onClose: () => void;
  /** false: there is no name to save. */
  onNext: () => boolean;
  onDelete?: () => void;
}

function DishSheet({ dish, categories, onChange, onClose, onNext, onDelete }: DishSheetProps) {
  const first = useRef<HTMLInputElement>(null);
  const price = useRef<HTMLInputElement>(null);
  const [nameless, setNameless] = useState(false);
  const next = () => {
    const saved = onNext();
    setNameless(!saved);
    first.current?.focus();
  };
  return (
    <Sheet title={dish.key === null ? 'Yangi taom' : "Taomni o'zgartirish"} onClose={onClose} foot={<MainButton onClick={next}>{dish.key === null ? 'Saqlash va yana' : 'Saqlash'}</MainButton>}>
      <TextField
        ref={first}
        data-first=""
        label="Nomi"
        placeholder="Masalan: Osh"
        value={dish.name}
        maxLength={120}
        enterKeyHint="next"
        autoCapitalize="sentences"
        wrong={nameless ? 'Taomning nomini yozing.' : null}
        onChange={({ target }) => {
          setNameless(false);
          onChange({ name: target.value });
        }}
        onKeyDown={({ key }) => key === 'Enter' && price.current?.focus()}
      />
      <TextField ref={price} label="Narxi, so'm" inputMode="numeric" placeholder="Masalan: 45 000" value={dish.price === '' ? '' : number(dish.price)} onChange={({ target }) => onChange({ price: sumDigits(target.value) })} onKeyDown={({ key }) => key === 'Enter' && next()} />
      <div>
        <Label>Turi</Label>
        <div className="flex flex-wrap gap-2">
          {categories.map(({ id, name }) => (
            <Chip key={id} on={dish.category_id === id} onClick={() => onChange({ category_id: id })}>{name}</Chip>
          ))}
        </div>
      </div>
      {onDelete && <div><TextButton onClick={onDelete}>Menyudan o'chirish</TextButton></div>}
    </Sheet>
  );
}
