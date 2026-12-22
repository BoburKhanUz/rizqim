'use client';

import type { ReactNode } from 'react';
import { CardSkeletons, EmptyState, formatNumber, type Language } from '@rizqim/ui';
import { Lock } from 'lucide-react';
import { useI18n } from '../../I18nProvider';
import { useMenuAccess } from '../../menu/access';

// Shared by the ingredient and recipe pages. No money is computed here: these helpers only format the server's strings.

// "95000.0000" -> "95000", "0.150" -> "0.15"
export const trimDecimal = (value: string): string => (value.includes('.') ? value.replace(/\.?0+$/, '') : value);

// What a person typed ("95 000", "1,5") as the decimal string the API takes; null when it is not one
export function decimalInput(text: string, { decimals = 3, negative = false } = {}): string | null {
  const value = text.replace(/\s/g, '').replace(',', '.');
  const pattern = new RegExp(`^${negative ? '-?' : ''}\\d{1,10}(\\.\\d{1,${decimals}})?$`);
  return pattern.test(value) ? value : null;
}

// A price with its decimals kept ("350,5 so'm"): formatMoney would round them away
export function exactMoney(value: string, language: Language): string {
  const [whole = '0', fraction] = trimDecimal(value).split('.');
  const currency = { uz: "so'm", ru: 'сум', en: 'UZS' }[language];
  return `${formatNumber(whole, language)}${fraction ? `${language === 'en' ? '.' : ','}${fraction}` : ''} ${currency}`;
}

// The pages open with costs.view or costs.manage; only costs.manage changes anything (the server checks each request)
export function CostingGate({ children }: { children: (canManage: boolean) => ReactNode }) {
  const { t } = useI18n();
  const access = useMenuAccess();
  if (access.isPending) return <CardSkeletons count={2} lines={2} label={t('loading')} />;
  const canManage = access.can('costs.manage');
  if (!canManage && !access.can('costs.view')) return <EmptyState icon={Lock} title={t('cost_forbidden')} />;
  return <>{children(canManage)}</>;
}

export function ErrorText({ message }: { message: string | null | undefined }) {
  return message ? (
    <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
      {message}
    </p>
  ) : null;
}
