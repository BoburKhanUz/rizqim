import type { ButtonHTMLAttributes, ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { Spinner } from '@rizqim/ui';
import { shopButtonClasses, type ShopButtonKind, type ShopButtonSize } from './classes';

export interface ShopButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  kind?: ShopButtonKind;
  // ink and soft: 52px, or 44px inside a card or a row
  size?: ShopButtonSize;
  fullWidth?: boolean;
  loading?: boolean;
  icon?: LucideIcon;
  // A sum at the other end of the button ("82 000 so'm")
  amount?: ReactNode;
}

// The button of the customer's screens. The main action of a page goes through useMainButton (the dock draws it): this one's
// `main` is for a sheet, a screen without the dock and an ActionBar.
export function ShopButton({ kind = 'ink', size, fullWidth, loading = false, icon: Icon, amount, className, disabled, children, type = 'button', ...rest }: ShopButtonProps) {
  return (
    <button type={type} disabled={disabled || loading} aria-busy={loading || undefined} className={shopButtonClasses({ kind, size, fullWidth, className })} {...rest}>
      {loading ? <Spinner className="size-5 shrink-0" /> : Icon && <Icon aria-hidden="true" className="size-5 shrink-0" />}
      {amount === undefined ? children : (
        <>
          <span className="min-w-0 flex-1 text-left">{children}</span>
          <span className="shrink-0 whitespace-nowrap">{amount}</span>
        </>
      )}
    </button>
  );
}
