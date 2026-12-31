import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Store as StoreIcon } from 'lucide-react';
import { AddressText } from '../features/address/AddressText';
import { useLanguageStore } from '../store/languageStore';
import { hapticFeedback } from '../lib/telegram';
import { hasSellerDetails, visibleSellerFields } from '../lib/receipts';
import { cx } from './ui';
import type { StoreSeller } from '../types';

// Wave P (receipts): who sells the food (consumer law art. 28-1: the seller's name, address and how to complain, shown
// before the order is placed and on it). Only the filled fields are shown; nothing at all without any. Complaints go to
// the app's complaint section, and to the restaurant's own contact when it gave one.
// `withTitle` false: the "Sotuvchi" heading and the legal name are shown by the caller (a disclosure's summary).
export function SellerInfo({
  seller,
  className,
  showOperator = false,
  withTitle = true,
}: {
  seller: StoreSeller | null | undefined;
  className?: string;
  showOperator?: boolean;
  withTitle?: boolean;
}) {
  const { t } = useLanguageStore();
  if (!hasSellerDetails(seller)) return null;
  const fields = visibleSellerFields(seller);
  const rows: { label: string; value: ReactNode }[] = [];
  if (withTitle && fields.legal_name) rows.push({ label: t('sellerName'), value: fields.legal_name });
  if (fields.tin) rows.push({ label: t('sellerTin'), value: fields.tin });
  if (fields.legal_address) rows.push({ label: t('sellerAddress'), value: <AddressText>{fields.legal_address}</AddressText> });
  if (fields.phone) rows.push({ label: t('sellerPhone'), value: fields.phone });

  return (
    <div data-testid="seller-info" className={cx('flex flex-col gap-2.5 rounded-button bg-soft p-4.5 text-note', className)}>
      {withTitle && (
        <p className="flex items-center gap-2.5 text-headline font-bold text-fg">
          <StoreIcon aria-hidden="true" className="size-5 shrink-0" />
          {t('sellerTitle')}
        </p>
      )}
      {rows.length > 0 && (
        <dl className="flex flex-col gap-1.5">
          {rows.map((row) => (
            <div key={row.label} className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3">
              <dt className="text-fg-muted">{row.label}</dt>
              <dd className="select-text break-words text-right font-semibold text-fg">{row.value}</dd>
            </div>
          ))}
        </dl>
      )}
      <p className="text-fg-muted">
        <span className="font-bold text-fg">{t('sellerComplaint')}: </span>
        <Link to="/complaints" onClick={() => hapticFeedback('light')} className="tap-area font-medium text-brand underline underline-offset-2">
          {t('sellerComplaintText')}
        </Link>
        {fields.complaint_contact && <span className="select-text"> {t('sellerComplaintContact', { contact: fields.complaint_contact })}</span>}
      </p>
      {showOperator && <p className="text-caption text-fg-muted">{t('sellerOperator')}</p>}
    </div>
  );
}

// Wave Q1 (e-commerce law art. 16): the store's return and refund terms. The server always sends a text (the store's own
// or the platform default); nothing is shown on an older backend that sends none.
export function ReturnPolicyInfo({ seller, className }: { seller: StoreSeller | null | undefined; className?: string }) {
  const { t } = useLanguageStore();
  const policy = seller?.return_policy?.trim();
  if (!policy) return null;
  return (
    <div data-testid="return-policy" className={cx('flex flex-col gap-2.5 rounded-button bg-soft p-4.5 text-note', className)}>
      <p className="select-text whitespace-pre-line break-words text-fg">{policy}</p>
      {seller?.return_policy_is_default && <p className="text-caption text-fg-muted">{t('returnPolicyDefaultNote')}</p>}
    </div>
  );
}
