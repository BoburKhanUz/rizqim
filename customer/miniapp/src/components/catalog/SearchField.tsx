import { Search, X } from 'lucide-react';
import { catalogTexts } from '../../i18n/extra/catalog';
import { platform } from '../../platform';
import { cx } from '../ui';
import { softFieldClass } from '../look/classes';

interface SearchFieldProps {
  value: string;
  onChange: (value: string) => void;
  placeholder: string;
  // Opened by a button: ready to type in at once
  autoFocus?: boolean;
  className?: string;
}

// The search box of the lists: 50px, 16px text, a clear button with a 44px target. The list is
// searched while typing, so in the installed app the keyboard's "Search" key only puts the keyboard away.
export function SearchField({ value, onChange, placeholder, autoFocus, className }: SearchFieldProps) {
  const t = catalogTexts.use();
  return (
    <div className={cx('relative', className)}>
      <Search aria-hidden="true" className="pointer-events-none absolute left-4 top-1/2 size-[22px] -translate-y-1/2 text-fg-muted" />
      <input
        type="text"
        autoFocus={autoFocus}
        enterKeyHint="search"
        aria-label={placeholder}
        placeholder={placeholder}
        value={value}
        onChange={(event) => onChange(event.target.value)}
        onKeyDown={(event) => {
          if (platform.kind === 'app' && event.key === 'Enter' && !event.nativeEvent.isComposing) event.currentTarget.blur();
        }}
        className={cx(softFieldClass, 'min-h-[50px]! py-2! pl-12! pr-12!', value && 'font-semibold')}
      />
      {value && (
        <button
          type="button"
          aria-label={t('clearSearch')}
          onClick={() => onChange('')}
          className="absolute right-1 top-[3px] flex size-11 cursor-pointer items-center justify-center text-fg-muted"
        >
          <X aria-hidden="true" className="size-5" />
        </button>
      )}
    </div>
  );
}
