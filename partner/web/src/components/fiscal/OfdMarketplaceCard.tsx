'use client';

import { Card, formatDateTime, Pill, type PillTone } from '@rizqim/ui';
import { useOfdMarketplaceCard, type OfdMarketplaceCard as CardData } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { labelFor } from '../reports/format';

type KomitentKey = 'registered' | 'manual' | 'missing' | 'unchecked';
const KOMITENT_TONE: Record<KomitentKey, PillTone> = { registered: 'success', manual: 'success', missing: 'danger', unchecked: 'neutral' };

// Wave F: how ready this store is for RIZQIM's own OFD receipts of online marketplace orders (GET /owner/fiscal/
// ofd-marketplace). Read only: the RIZQIM team switches a store on and confirms its komitent registration; the owner sees
// the state and what is theirs to do (register RIZQIM on my.soliq.uz, fill the MXIK and package codes). Nothing is shown
// while the platform's master switch is off, while loading or when the answer fails — the page works without this card.
export function OfdMarketplaceCard() {
  const card = useOfdMarketplaceCard();
  if (!card.data?.available || !card.data.card) return null;
  return <CardBody data={card.data.card} />;
}

function CardBody({ data }: { data: CardData }) {
  const { t, language } = useI18n();
  // The server names registered | manual | missing, or null while not checked yet
  const status = data.komitent.status;
  const komitent: KomitentKey = status === 'registered' || status === 'manual' || status === 'missing' ? status : 'unchecked';
  const local = data.local;
  const charges = (keys: string[]) => keys.map((key) => labelFor(t, 'fiscal_charge_', key)).join(', ');

  const todo: string[] = [];
  if (!local.fiscal_enabled) todo.push(t('fiscal_ofd_todoFiscal'));
  if (local.komitent_id === null) todo.push(t('fiscal_ofd_todoTin'));
  if (data.komitent.status !== 'registered' && data.komitent.status !== 'manual') {
    todo.push(data.commissioner_tin ? t('fiscal_ofd_todoRegister', { tin: data.commissioner_tin }) : t('fiscal_ofd_todoRegisterNoTin'));
  }
  if (local.products_missing_mxik > 0) todo.push(t('fiscal_ofd_todoMxik', { n: local.products_missing_mxik }));
  if (local.products_missing_package > 0) {
    const names = local.products_missing_package_sample.map((product) => product.name);
    const more = local.products_missing_package > names.length ? ', …' : '';
    todo.push(t('fiscal_ofd_todoPackage', { n: local.products_missing_package, names: names.join(', ') + more }));
  }
  if (local.charges_missing_mxik.length > 0) todo.push(t('fiscal_ofd_todoChargesMxik', { names: charges(local.charges_missing_mxik) }));
  if (local.charges_missing_package.length > 0) todo.push(t('fiscal_ofd_todoChargesPackage', { names: charges(local.charges_missing_package) }));
  const problems = data.last_check?.mxik.problems ?? [];

  return (
    <Card className="flex flex-col gap-3">
      <div className="flex flex-col gap-1">
        <h2 className="text-headline font-bold text-fg">{t('fiscal_ofd_title')}</h2>
        <p className="text-footnote text-fg-muted">{t('fiscal_ofd_intro')}</p>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <Pill tone={data.ready ? 'success' : 'warning'}>{data.ready ? t('fiscal_ofd_ready') : t('fiscal_ofd_notReady')}</Pill>
        <Pill tone={data.enabled ? 'success' : 'neutral'}>{data.enabled ? t('fiscal_ofd_on') : t('fiscal_ofd_off')}</Pill>
        <Pill tone={KOMITENT_TONE[komitent]}>{t(`fiscal_ofd_kom_${komitent}`)}</Pill>
      </div>
      <p className="flex flex-wrap gap-x-3 gap-y-1 text-footnote text-fg-muted">
        {local.komitent_id && <span>{t('fiscal_ofd_yourId', { id: local.komitent_id })}</span>}
        {data.komitent.checked_at && <span>{t('fiscal_ofd_komChecked', { at: formatDateTime(data.komitent.checked_at, language) })}</span>}
      </p>
      {data.komitent.detail && <p className="break-words text-footnote text-fg">{data.komitent.detail}</p>}

      <div className="flex flex-col gap-1">
        <h3 className="text-footnote font-bold text-fg-muted">{t('fiscal_ofd_todo')}</h3>
        {todo.length === 0 ? (
          <p className="text-footnote text-fg">{t('fiscal_ofd_todoNone')}</p>
        ) : (
          <ul aria-label={t('fiscal_ofd_todo')} className="flex list-disc flex-col gap-1 pl-5 text-footnote text-fg">
            {todo.map((line) => (
              <li key={line} className="break-words">
                {line}
              </li>
            ))}
          </ul>
        )}
        {!data.enabled && <p className="text-footnote text-fg-muted">{t('fiscal_ofd_offText')}</p>}
      </div>

      {data.last_check && problems.length > 0 && (
        <div className="flex flex-col gap-1">
          <h3 className="text-footnote font-bold text-fg-muted">{t('fiscal_ofd_check', { at: formatDateTime(data.last_check.checked_at, language) })}</h3>
          <ul aria-label={t('fiscal_ofd_check', { at: formatDateTime(data.last_check.checked_at, language) })} className="flex flex-col gap-1 text-footnote text-fg">
            {problems.map((problem, index) => (
              <li key={`${problem.mxik}:${problem.package_code ?? ''}:${index}`} className="break-words">
                {t('fiscal_ofd_checkMxik', { mxik: problem.mxik, text: problem.text })}
                {problem.products.length > 0 && <span className="text-fg-muted"> · {problem.products.map((product) => product.name).join(', ')}</span>}
                {problem.charges.length > 0 && <span className="text-fg-muted"> · {charges(problem.charges)}</span>}
              </li>
            ))}
          </ul>
        </div>
      )}
    </Card>
  );
}
