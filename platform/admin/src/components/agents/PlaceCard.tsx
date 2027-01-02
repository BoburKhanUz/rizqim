'use client';

import Link from 'next/link';
import { useId, useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft, Check, Clock, ExternalLink, MapPin, TriangleAlert } from 'lucide-react';
import { BlobImage, Button, Card, cx, EmptyState, Field, fieldClass, formatMoney, FormError, InlineError, NBSP, Pill, Skeleton } from '@rizqim/ui';
import { keyAfter, useApprovePlace, usePlace, usePlacePhoto, useReturnPlace, type PhotoKind, type PlaceReview } from '@/lib/api/agents';
import { ApiError } from '@/lib/api/client';
import { idempotencyKey } from '@/lib/api/orders';
import { errorText, fieldError } from '@/lib/errors';
import { when } from '@/lib/format';
import type { MapConfig } from '@/lib/map';
import { isMessageKey } from '@/i18n';
import { useCan } from '../AuthProvider';
import { LoadState } from '../delivery/LoadState';
import { ReasonDialog } from '../finance/ReasonDialog';
import { useT } from '../I18nProvider';
import { MovePlacesDialog } from './AgentDialogs';
import { isWhole } from './agentsModel';
import { Phone } from './Phone';
import { PlaceMap } from './PlaceMap';

type T = ReturnType<typeof useT>;

const LINK = 'inline-flex min-h-11 items-center gap-1.5 text-footnote font-bold text-brand hover:underline';

// One place an agent has brought: what the server knows of it, its picture and point, and the office's decision after a call to
// the restaurant's owner. Refusing it for good is done in its application.
export function PlaceCard({ uuid, canManage, tiles, onBack, onDone }: { uuid: string; canManage: boolean; tiles: MapConfig; onBack: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const { can } = useCan();
  const query = usePlace(uuid);
  const [doing, setDoing] = useState<'return' | 'move' | null>(null);
  const back = (
    <button type="button" onClick={onBack} className={cx(LINK, 'self-start lg:hidden')}>
      <ArrowLeft aria-hidden="true" className="size-4" />
      {t('agents_back')}
    </button>
  );

  const place = query.data;
  if (!place) {
    const missing = query.error instanceof ApiError && query.error.status === 404;
    return (
      <div className="flex flex-col gap-2">
        {back}
        {missing ? <EmptyState icon={MapPin} title={t('agents_notFound')} /> : <LoadState query={query} />}
      </div>
    );
  }

  const checking = place.step === 'in_review';
  const pictures = (['outside', 'stand'] as const).filter((kind) => (kind === 'outside' ? place.photo : place.stand_photo));
  return (
    <div className="flex flex-col gap-2">
      {back}
      <Card className="grid grid-cols-1 gap-x-6 gap-y-4 md:p-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] xl:grid-rows-[auto_1fr]">
        <div className="flex min-w-0 flex-col gap-4">
          <div className="flex flex-col gap-1.5">
            <div className="flex flex-wrap items-center gap-2">
              <h2 className="text-headline font-bold text-fg [overflow-wrap:anywhere]">{place.name}</h2>
              <Pill tone={checking ? 'info' : 'neutral'}>{place.step_label}</Pill>
              {place.agent.state === 'blocked' && <Pill tone="danger">{t('agents_agentBlocked')}</Pill>}
            </div>
            <p className="text-body text-fg-muted">{describe(place, t)}</p>
            <p className="text-footnote text-fg-muted">{[t('agents_agentLine', { name: place.agent.name }), place.submitted_at && t('agents_sentAt', { time: when(place.submitted_at) })].filter(Boolean).join('. ')}</p>
            {place.step === 'returned' && place.return_reason && <p className="break-words text-footnote text-warning-soft-fg">{t('agents_returned', { reason: place.return_reason })}</p>}
          </div>
          <Facts place={place} checking={checking} />
        </div>
        {/* Before the decision on a phone, beside the whole of it on a wide screen */}
        <div className="flex min-w-0 flex-col gap-4 xl:col-start-2 xl:row-span-2 xl:row-start-1">
          {pictures.length > 0 && (
            <div className={cx('grid gap-4 xl:grid-cols-1', pictures.length > 1 && 'grid-cols-2')}>
              {pictures.map((kind) => (
                <PlacePhoto key={kind} uuid={uuid} kind={kind} />
              ))}
            </div>
          )}
          {!place.photo && <p className="rounded-control bg-surface-2 px-3 py-6 text-center text-footnote text-fg-muted">{t('agents_photoNone')}</p>}
          {place.lat !== null && place.lng !== null && <PlaceMap tiles={tiles} name={place.name} lat={place.lat} lng={place.lng} />}
        </div>
        <div className="flex min-w-0 flex-col gap-4">
          {checking && canManage && can('stores.manage') && <ApproveForm place={place} onDone={onDone} />}
          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            {checking && canManage && (
              <Button variant="secondary" onClick={() => setDoing('return')}>
                {t('agents_return')}
              </Button>
            )}
            {canManage && place.agent.state === 'blocked' && place.step !== 'open' && place.step !== 'released' && (
              <Button variant="secondary" onClick={() => setDoing('move')}>
                {t('agents_moveOne')}
              </Button>
            )}
            {place.application && can('stores.view') && (
              <Link href={place.application.store_id ? `/stores/${place.application.store_id}` : `/stores/applications/${place.application.uuid}`} className={LINK}>
                {t(place.application.store_id ? 'agents_store' : 'agents_application')}
                <ExternalLink aria-hidden="true" className="size-3.5" />
              </Link>
            )}
          </div>
        </div>
      </Card>
      {doing === 'return' && <ReturnDialog uuid={uuid} name={place.name} onClose={() => setDoing(null)} onDone={onDone} />}
      {doing === 'move' && <MovePlacesDialog agent={place.agent} place={place} onClose={() => setDoing(null)} onDone={onDone} />}
    </div>
  );
}

// "Navoiy ko'chasi, 24. Choyxona, 09:00 – 22:00, o'zi yetkazadi"
function describe({ address, district, kind_label, work }: PlaceReview, t: T): string {
  const how = [
    kind_label,
    work?.open && work.close && `${work.open}${NBSP}–${NBSP}${work.close}`,
    work?.delivery && (work.delivery_fee ? t('agents_selfDeliveryFee', { fee: formatMoney(work.delivery_fee, 'uz') }) : t('agents_selfDelivery')),
    work?.pickup && t('agents_pickup'),
  ];
  return [[district?.name, address].filter(Boolean).join(', '), how.filter(Boolean).join(', ')].filter(Boolean).join('. ');
}

const MARK = {
  ok: [Check, 'bg-success-soft text-success-soft-fg'],
  look: [TriangleAlert, 'bg-warning-soft text-warning-soft-fg'],
  todo: [Clock, 'bg-info-soft text-info-soft-fg'],
} as const;

function Fact({ mark, title, children }: { mark: keyof typeof MARK; title: string; children: ReactNode }) {
  const [Icon, tone] = MARK[mark];
  return (
    <li className="flex gap-3 py-3">
      <span aria-hidden="true" className={cx('mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full', tone)}>
        <Icon className="size-4" />
      </span>
      <div className="flex min-w-0 flex-1 flex-col gap-1 text-footnote text-fg-muted">
        <p className="text-body font-bold text-fg">{title}</p>
        {children}
      </div>
    </li>
  );
}

const Unfold = ({ title, children }: { title: string; children: ReactNode }) => (
  <details>
    <summary className="min-h-11 cursor-pointer content-center font-bold text-brand">{title}</summary>
    {children}
  </details>
);

function Facts({ place, checking }: { place: PlaceReview; checking: boolean }) {
  const t = useT();
  const { consent, point, menu, duplicates, staff } = place.facts;
  const mark = (ok: boolean) => (ok ? 'ok' : 'look');
  const word = (key: string) => (isMessageKey(key) ? t(key) : key);
  return (
    <ul aria-label={t('agents_facts')} className="divide-y divide-line border-y border-line">
      <Fact mark={mark(consent.ok)} title={t(consent.ok ? 'agents_consentOk' : 'agents_consentLook')}>
        <p>{consent.at ? t(consent.via === 'bot' ? 'agents_consent_bot' : 'agents_consent_sms', { time: when(consent.at) }) : t('agents_consentNone')}</p>
        {consent.phone_had_consent_before && <p className="text-fg">{t('agents_consentBefore')}</p>}
        {consent.is_agent && <p className="text-fg">{t('agents_ownerAgent')}</p>}
        {consent.asked_name && <p className="text-fg">{t('agents_consentName', { name: consent.asked_name })}</p>}
        {consent.applicant && (
          <p className="flex flex-wrap items-center gap-x-2 text-fg">
            {t('agents_consentApplicant', { name: consent.applicant.name })}
            <Phone phone={consent.applicant.phone} />
          </p>
        )}
        {consent.words && (
          <Unfold title={t('agents_consentWords')}>
            <p className="whitespace-pre-wrap break-words">{consent.words}</p>
          </Unfold>
        )}
      </Fact>
      <Fact mark={mark(point.ok)} title={t(point.ok ? 'agents_pointOk' : 'agents_pointLook')}>
        <p>{point.metres === null ? t('agents_pointNone') : t(point.accuracy_m === null ? 'agents_pointMetres' : 'agents_pointAccuracy', { metres: point.metres, accuracy: point.accuracy_m ?? '' })}</p>
      </Fact>
      <Fact mark={mark(menu.ok)} title={t(menu.ok ? 'agents_menuOk' : 'agents_menuLook')}>
        <p>{[t(menu.with_price === menu.dishes ? 'agents_menuAll' : 'agents_menuSome', { count: menu.dishes, priced: menu.with_price }), !menu.ok && menu.min !== null && menu.dishes < menu.min && t('agents_menuMin', { count: menu.min })].filter(Boolean).join(', ')}</p>
        {place.menu.length > 0 && (
          <Unfold title={t('agents_menuList')}>
            <ul className="divide-y divide-line">
              {place.menu.map((dish) => (
                <li key={dish.key} className="flex items-baseline justify-between gap-3 py-1.5">
                  <span className="min-w-0 text-fg [overflow-wrap:anywhere]">
                    {dish.name}
                    {dish.category && <span className="block text-caption text-fg-muted">{dish.category}</span>}
                  </span>
                  <span className="shrink-0 tabular-nums text-fg">{dish.price === null ? t('agents_noPrice') : formatMoney(dish.price, 'uz')}</span>
                </li>
              ))}
            </ul>
          </Unfold>
        )}
      </Fact>
      <Fact mark={mark(duplicates.ok)} title={t(duplicates.ok ? 'agents_dupOk' : 'agents_dupLook')}>
        {duplicates.rows.length === 0 && <p>{t('agents_dupNone')}</p>}
        {duplicates.rows.map((row, index) => (
          <p key={index} className="break-words">
            <span className="font-bold text-fg">{`${word(`agents_dup_${row.kind}`)}: ${row.name}`}</span>
            {` ${[row.address, row.metres !== null && t('agents_dupMetres', { metres: row.metres }), row.same.length > 0 && t('agents_dupSame', { same: row.same.map((same) => word(`agents_same_${same}`)).join(', ') })].filter(Boolean).join(', ')}`}
          </p>
        ))}
      </Fact>
      <Fact mark={mark(staff.ok)} title={t('agents_staff')}>
        <p className="flex flex-wrap items-center gap-x-2">
          {staff.self ? t('agents_staffSelf') : (staff.name ?? t('agents_staffNone'))}
          {!staff.self && staff.phone && <Phone phone={staff.phone} />}
        </p>
        {staff.employee_elsewhere && <p className="text-fg">{t('agents_staffElsewhere')}</p>}
        {staff.is_agent && <p className="text-fg">{t('agents_staffAgent')}</p>}
      </Fact>
      {checking && (
        <Fact mark="todo" title={t('agents_call')}>
          <p className="flex flex-wrap items-center gap-x-2">
            {place.owner_name}
            <Phone phone={place.owner_phone} />
          </p>
          <p>{t('agents_callText')}</p>
          {!staff.self && staff.name && staff.phone && <p>{t('agents_callStaff', { name: staff.name, phone: staff.phone })}</p>}
          {place.owner_phone && !isWhole(place.owner_phone) && <p className="text-fg">{t('agents_callMasked')}</p>}
        </Fact>
      )}
    </ul>
  );
}

// The call has been made: who sells by the papers, and the restaurant is made. It stays hidden until the agent opens it
function ApproveForm({ place, onDone }: { place: PlaceReview; onDone: (message: string) => void }) {
  const t = useT();
  const approve = useApprovePlace(place.uuid);
  const [tin, setTin] = useState(place.tin ?? '');
  const [legalName, setLegalName] = useState('');
  const [samePerson, setSamePerson] = useState(false);
  const [key, setKey] = useState(idempotencyKey);
  // Other words are another request
  const typed = (set: () => void) => {
    set();
    setKey(idempotencyKey());
  };
  const refusal = approve.error instanceof ApiError ? approve.error : null;
  const askSame = samePerson || refusal?.code === 'owner_phone_employee';
  const store = refusal?.code === 'duplicate' ? (refusal.data.store as { id: number; name: string } | null | undefined) : null;
  const problems = { tin: refusal?.code === 'tin_invalid' ? refusal.message : fieldError(approve.error, 'tin'), legalName: fieldError(approve.error, 'legal_name') };
  const needsId = useId();
  const ready = tin.length === 9 && legalName.trim().length >= 2;

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (approve.isPending || !ready) return;
    approve.mutate(
      { input: { version: place.version, called: true, tin, legal_name: legalName.trim(), ...(samePerson ? { owner_is_employee: true } : {}) }, key },
      { onSuccess: ({ message }) => onDone(message), onError: (error) => setKey(keyAfter(key, error)) },
    );
  };

  return (
    <form onSubmit={submit} className="flex flex-col gap-4">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
        <Field label={t('agents_tin')} hint={t('agents_tinHint')} error={problems.tin}>
          {(control) => <input {...control} required inputMode="numeric" autoComplete="off" maxLength={9} className={fieldClass} value={tin} onChange={(event) => typed(() => setTin(event.target.value.replace(/\D/g, '').slice(0, 9)))} />}
        </Field>
        <Field label={t('agents_legalName')} hint={t('agents_legalNameHint')} error={problems.legalName}>
          {(control) => <input {...control} required autoComplete="off" maxLength={255} className={fieldClass} value={legalName} onChange={(event) => typed(() => setLegalName(event.target.value))} />}
        </Field>
      </div>
      <FormError message={approve.error && !problems.tin && !problems.legalName ? errorText(approve.error, t) : null} />
      {store && (
        <Link href={`/stores/${store.id}`} className={LINK}>
          {store.name}
          <ExternalLink aria-hidden="true" className="size-3.5" />
        </Link>
      )}
      {askSame && (
        <label className="flex min-h-11 cursor-pointer items-center gap-3 text-footnote text-fg">
          <input type="checkbox" className="size-5 shrink-0 accent-[var(--color-brand)]" checked={samePerson} onChange={(event) => typed(() => setSamePerson(event.target.checked))} />
          <span>{t('agents_samePerson')}</span>
        </label>
      )}
      <Button type="submit" loading={approve.isPending} disabled={!ready} aria-describedby={ready ? undefined : needsId} className="sm:self-start">
        {t('agents_approve')}
      </Button>
      {!ready && (
        <p id={needsId} className="text-footnote text-fg-muted">
          {t('agents_approveNeeds')}
        </p>
      )}
    </form>
  );
}

function ReturnDialog({ uuid, name, onClose, onDone }: { uuid: string; name: string; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const giveBack = useReturnPlace(uuid);
  const problem = fieldError(giveBack.error, 'reason');
  return (
    <ReasonDialog
      title={`${t('agents_return')}: ${name}`}
      text={t('agents_returnText')}
      submitLabel={t('agents_return')}
      busy={giveBack.isPending}
      error={giveBack.error && !problem ? errorText(giveBack.error, t) : null}
      reasonError={problem}
      onClose={onClose}
      onSubmit={(reason) => giveBack.mutate({ reason }, { onSuccess: ({ message }) => onDone(message) })}
    />
  );
}

function PlacePhoto({ uuid, kind }: { uuid: string; kind: PhotoKind }) {
  const t = useT();
  const photo = usePlacePhoto(uuid, kind);
  if (photo.data) return <BlobImage blob={photo.data.blob} alt={t(`agents_photo_${kind}`)} openLabel={t('agents_photoOpen')} failedText={t('agents_photoFailed')} />;
  if (photo.isError) return <InlineError title={t('agents_photoFailed')} message={errorText(photo.error, t)} retryLabel={t('retry')} retrying={photo.isFetching} onRetry={() => void photo.refetch()} className="bg-surface-2" />;
  return (
    <div role="status" aria-busy="true" aria-label={t('loading')}>
      <Skeleton className="h-48 w-full" />
    </div>
  );
}
