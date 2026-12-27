import { Search, X } from 'lucide-react';
import { catalogTexts } from '../../i18n/extra/catalog';
import { platform } from '../../platform';
import { fieldClass } from '../ui';

interface SearchFieldProps {
  value: string;
  onChange: (value: string) => void;
  placeholder: string;
}

// The search box of the lists: 44px, 17px text, a clear button with a 44px target. The list is
// searched while typing, so in the installed app the keyboard's "Search" key only puts the keyboard away.
export function SearchField({ value, onChange, placeholder }: SearchFieldProps) {
  const t = catalogTexts.use();
  return (
    <div className="relative">
      <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-fg-muted" />
      <input
        type="text"
        enterKeyHint="search"
        aria-label={placeholder}
        placeholder={placeholder}
        value={value}
        onChange={(event) => onChange(event.target.value)}
        onKeyDown={(event) => {
          if (platform.kind === 'app' && event.key === 'Enter' && !event.nativeEvent.isComposing) event.currentTarget.blur();
        }}
        className={`${fieldClass} pl-10 pr-11`}
      />
      {value && (
        <button
          type="button"
          aria-label={t('clearSearch')}
          onClick={() => onChange('')}
          className="absolute right-0 top-0 flex size-11 cursor-pointer items-center justify-center text-fg-muted"
        >
          <X aria-hidden="true" className="size-5" />
        </button>
      )}
    </div>
  );
}
