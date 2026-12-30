'use client';

import Link from 'next/link';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { AlertTriangle } from 'lucide-react';
import { Button, Card, cx, formatKm, formatMoney, FormError, Notice } from '@rizqim/ui';
import {
  getApiFieldError,
  useDeliveryPriceTable,
  useDispatchSettings,
  useSaveDeliveryPricing,
  useStoreSettings,
  type DeliveryPriceRow,
  type DeliveryPricing,
  type DeliveryPricingBranch,
  type DeliveryPricingMode,
  type DistanceNumbers,
} from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { branchForms, inputOf, NUMBER_FIELDS, type BranchForm, type Edits, type NumberField as Field, type Typed } from './deliveryPricing';
import { errorText } from './errors';
import { Choice, NumberField } from './fields';

const MODES = ['single', 'zones', 'distance'] as const satisfies readonly DeliveryPricingMode[];
// Somebody still typing is not told off, nor is the server asked
const SETTLE_MS = 500;

function useSettled<T>(value: T): T {
  const [settled, setSettled] = useState(value);
  useEffect(() => {
    if (value === settled) return;
    const timer = setTimeout(() => setSettled(value), SETTLE_MS);
    return () => clearTimeout(timer);
  }, [value, settled]);
  return settled;
}

const LINK = 'font-bold text-brand hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

function Warning({ children }: { children: ReactNode }) {
  return (
    <p role="note" className="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg">
      <AlertTriangle aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
      <span className="min-w-0">{children}</span>
    </p>
  );
}

// How the store prices its deliveries (docs/ZONES.md "Narx usuli"): one price, zones or by the kilometre, and for the last
// one the numbers of each branch with what they come to. Nothing is in force until it is saved, the way and the numbers
// together. The zones themselves are drawn below, on the page as it was.
export function DeliveryPricingForm({
  pricing,
  mode,
  onMode,
  hasZones,
}: {
  pricing: DeliveryPricing;
  // Chosen on the screen, saved or not
  mode: DeliveryPricingMode;
  onMode: (mode: DeliveryPricingMode | null) => void;
  hasZones: boolean;
}) {
  const { t, language } = useI18n();
  const settings = useStoreSettings();
  const save = useSaveDeliveryPricing();
  const [edits, setEdits] = useState<Edits>({});
  const [checked, setChecked] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);

  const forms = branchForms(pricing.branches, edits);
  const input = inputOf(pricing, mode, forms);
  const dirty = input === null || Object.keys(input).length > 0;
  const free = mode === 'distance' && forms.some(({ form }) => form !== null && form.free !== null);
  // Only a store with the courier app has these: any other answer, and there is nothing to warn of
  const couriers = useDispatchSettings({ enabled: free });
  const fee = settings.data?.payment_settings?.delivery_fee;

  const touched = () => {
    setNotice(null);
    if (!save.isPending) save.reset();
  };
  const choose = (next: DeliveryPricingMode) => {
    touched();
    onMode(next);
  };
  const edit = (branch: DeliveryPricingBranch, part: Partial<Typed>) => {
    touched();
    setEdits((before) => ({ ...before, [branch.id]: { ...before[branch.id], ...part } }));
  };
  const undo = () => {
    touched();
    setEdits({});
    setChecked(false);
    onMode(null);
  };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    setChecked(true);
    if (input === null || !dirty || save.isPending) return;
    setNotice(null);
    save.mutate(input, {
      onSuccess: () => {
        setEdits({});
        setChecked(false);
        onMode(null);
        setNotice(t('zones_method_saved'));
      },
    });
  };
  const refusalOf = (branch: DeliveryPricingBranch, field: Field) => {
    const index = save.variables?.branches?.findIndex((row) => row.branch_id === branch.id) ?? -1;
    return save.error && index >= 0 ? getApiFieldError(save.error, `branches.${index}.${field}`) : undefined;
  };
  const isUnderField = forms.some(({ branch }) => NUMBER_FIELDS.some((field) => refusalOf(branch, field)));

  return (
    <form onSubmit={submit} noValidate className="mb-4 flex max-w-4xl flex-col gap-4">
      <Notice message={notice} />
      <Card className="flex flex-col gap-2">
        <Choice
          name="delivery_pricing"
          legend={t('zones_method')}
          options={MODES.map((id) => ({ id, label: t(`zones_method_${id}`), text: t(`zones_method_${id}Text`) }))}
          value={mode}
          onChange={choose}
        />
        {mode !== 'zones' && (
          <p className="border-t border-line pt-3 text-footnote text-fg-muted">
            {mode === 'single' && fee !== undefined && `${t('zones_method_feeNow', { price: formatMoney(fee ?? 0, language) })} `}
            {t('zones_method_minNow', { min: formatMoney(pricing.min_order_amount, language) })}{' '}
            <Link href="/settings" className={LINK}>
              {t('zones_method_inSettings')}
            </Link>
          </p>
        )}
        {mode !== 'zones' && hasZones && <p className="text-footnote text-fg-muted">{t('zones_method_zonesKept')}</p>}
      </Card>

      {mode === 'distance' &&
        forms.map((entry) => (
          <BranchCard key={entry.branch.id} entry={entry} named={forms.length > 1} checked={checked} refusalOf={(field) => refusalOf(entry.branch, field)} onEdit={(part) => edit(entry.branch, part)} />
        ))}

      {free && couriers.data?.pay_mode === 'delivery_fee' && <Warning>{t('zones_km_courierFree')}</Warning>}
      {checked && input === null && <FormError message={t('zones_km_fix')} />}
      {save.error && !isUnderField && <FormError message={errorText(save.error, t)} />}
      {dirty && (
        <div className="flex flex-wrap items-center gap-3">
          <Button type="submit" loading={save.isPending}>
            {t('mgmt_save')}
          </Button>
          <Button variant="secondary" disabled={save.isPending} onClick={undo}>
            {t('mgmt_cancel')}
          </Button>
          <span className="text-footnote text-fg-muted">{t('cour_set_unsaved')}</span>
        </div>
      )}
    </form>
  );
}

function BranchCard({
  entry: { branch, form, source, keeps },
  named,
  checked,
  refusalOf,
  onEdit,
}: {
  entry: BranchForm;
  // A store with one branch needs no name on it
  named: boolean;
  checked: boolean;
  refusalOf: (field: Field) => string | undefined;
  onEdit: (part: Partial<Typed>) => void;
}) {
  const { t, language } = useI18n();
  const typed = JSON.stringify(form?.typed);
  const settled = useSettled(typed) === typed;
  const radius = t('zones_km_radius', { km: formatKm(branch.radius_km, language) });
  const branches = (
    <Link href="/branches" className={LINK}>
      {t('zones_km_toBranches')}
    </Link>
  );
  const field = (key: Field, label: string, unit: string, hint?: string) => {
    const problem = form?.problems[key];
    // An empty field is asked for only when saving
    const shown = problem && (checked || (settled && form.typed[key].trim() !== '')) ? t(problem) : undefined;
    return <NumberField label={label} value={form?.typed[key] ?? ''} onChange={(value) => onEdit({ [key]: value })} suffix={unit} hint={hint} error={shown ?? refusalOf(key)} />;
  };

  return (
    <Card className="flex flex-col gap-4" role="group" aria-label={branch.name}>
      {named && <h2 className="text-headline font-bold text-fg [overflow-wrap:anywhere]">{branch.name}</h2>}
      {!branch.has_point && (
        <Warning>
          {t('zones_km_noPoint')} {branches}
        </Warning>
      )}
      {form === null ? (
        <div className="flex flex-col items-start gap-3">
          <p className="text-footnote text-fg-muted">
            {t(keeps ? 'zones_km_keeps' : 'zones_km_inherits', { name: source ?? '' })} {branch.has_point && radius}
          </p>
          <Button variant="secondary" onClick={() => onEdit({})}>
            {t('zones_km_ownPrice')}
          </Button>
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
          <div className="grid grid-cols-1 content-start gap-4 sm:grid-cols-2">
            {field('base_fee', t('zones_km_base'), t('cour_set_moneyUnit'))}
            {field('included_km', t('zones_km_included'), t('zones_km_unit'))}
            {field('per_km_fee', t('zones_km_perKm'), t('cour_set_moneyUnit'))}
            {field('max_fee', t('zones_km_max'), t('cour_set_moneyUnit'), t('zones_km_maxHint'))}
            {field('free_delivery_from', t('zones_km_free'), t('cour_set_moneyUnit'), t('zones_freeFromHint'))}
          </div>
          <PriceTable branch={branch} numbers={form.numbers} saved={!form.changed} radius={radius} toBranches={branches} />
        </div>
      )}
    </Card>
  );
}

// What 1, 3, 5 and 10 km cost by the numbers on the screen: the server's own arithmetic, asked for when the typing pauses
function PriceTable({ branch, numbers, saved, radius, toBranches }: { branch: DeliveryPricingBranch; numbers: DistanceNumbers | null; saved: boolean; radius: string; toBranches: ReactNode }) {
  const { t, language } = useI18n();
  const wanted = saved || numbers === null ? null : JSON.stringify(numbers);
  const asked = useSettled(wanted);
  const table = useDeliveryPriceTable(branch.id, asked === null ? null : (JSON.parse(asked) as DistanceNumbers));
  const rows: DeliveryPriceRow[] | null | undefined = saved ? branch.table : numbers === null ? null : table.data;
  // The prices of what was typed before are not passed off as those of what is typed now
  const isOld = !saved && (asked !== wanted || table.isPlaceholderData);
  const isBeyond = rows?.some((row) => row.reachable === false) === true;

  return (
    <section aria-label={t('zones_km_table')} className="flex flex-col gap-2 rounded-control bg-surface-2 p-4 lg:self-start">
      <h3 className="text-footnote font-bold text-fg-muted">{t('zones_km_table')}</h3>
      {numbers !== null && !saved && table.isError && asked === wanted ? (
        <div role="alert" className="flex flex-col items-start gap-2 text-footnote text-danger-soft-fg">
          {t('zones_km_tableError')}
          <Button variant="secondary" loading={table.isFetching} onClick={() => void table.refetch()}>
            {t('retry')}
          </Button>
        </div>
      ) : numbers === null ? (
        <p className="text-footnote text-fg-muted">{t('zones_km_tableEmpty')}</p>
      ) : !rows ? (
        <p role="status" className="text-footnote text-fg-muted">
          {t('loading')}
        </p>
      ) : (
        <dl aria-busy={isOld} className={cx('flex flex-col divide-y divide-line transition-opacity', isOld && 'opacity-50')}>
          {rows.map((row) => (
            <div key={row.km} className="flex items-baseline justify-between gap-3 py-2">
              <dt className="text-body text-fg-muted">{t('zones_km_road', { km: formatKm(row.km, language) })}</dt>
              <dd className={cx('text-right', row.reachable === false ? 'text-footnote text-fg-muted' : 'text-body font-bold text-fg')}>
                {row.reachable === false ? t('zones_km_beyond') : formatMoney(row.fee, language)}
              </dd>
            </div>
          ))}
        </dl>
      )}
      {isBeyond && (
        <p className="text-footnote text-fg-muted">
          {radius} {toBranches}
        </p>
      )}
    </section>
  );
}
