'use client';

import { Card, formatOrderCode, formatTime, Pill, Section } from '@rizqim/ui';
import { useDeliveryToday } from '@/lib/api/delivery';
import { useT } from '../I18nProvider';
import { Row } from '../finance/ReasonDialog';
import { LoadState } from './LoadState';

// Bugun: who is on shift, what is on the way, and how many of today's orders RIZQIM's couriers carried. Read only.
export function TodayPanel() {
  const t = useT();
  const today = useDeliveryToday();
  const data = today.data;
  if (!data) return <LoadState query={today} />;
  const counts = [
    ['delivery_ordersToday', data.counts.orders],
    ['delivery_withCourier', data.counts.courier],
    ['delivery_withRestaurant', data.counts.restaurant],
    ['delivery_searching', data.counts.searching],
  ] as const;

  return (
    <div className="flex max-w-5xl flex-col gap-4">
      <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {counts.map(([label, count]) => (
          <Card key={label} className="flex flex-col gap-1">
            <dt className="text-footnote font-bold text-fg-muted">{t(label)}</dt>
            <dd className="text-title font-bold text-fg">{count}</dd>
          </Card>
        ))}
      </dl>
      <div className="grid items-start gap-4 lg:grid-cols-2">
        <Section title={t('delivery_onShift')}>
          <Card padded={false}>
            {data.couriers.length === 0 && <p className="p-4 text-footnote text-fg-muted">{t('delivery_onShiftEmpty')}</p>}
            <ul className="divide-y divide-line">
              {data.couriers.map((courier) => (
                <li key={courier.id} className="flex items-center justify-between gap-3 px-4 py-3">
                  <span className="flex min-w-0 flex-col">
                    <span className="break-words text-body font-bold text-fg">{courier.name}</span>
                    <span className="text-footnote text-fg-muted">{[courier.zone, t('delivery_since', { time: formatTime(courier.since) })].filter(Boolean).join(' · ')}</span>
                  </span>
                  <Pill tone={courier.state === 'free' ? 'success' : 'info'}>{courier.state_label}</Pill>
                </li>
              ))}
            </ul>
          </Card>
        </Section>
        <Section title={t('delivery_onWay')}>
          <Card padded={false}>
            {data.deliveries.length === 0 && <p className="p-4 text-footnote text-fg-muted">{t('delivery_onWayEmpty')}</p>}
            <ul className="divide-y divide-line">
              {data.deliveries.map((row) => (
                <li key={row.order.uuid} className="flex items-center justify-between gap-3 px-4 py-3">
                  <span className="flex min-w-0 flex-col">
                    <span className="text-body font-bold text-fg">{formatOrderCode(row.order)}</span>
                    <span className="break-words text-footnote text-fg-muted">{[row.restaurant, row.courier.name].filter(Boolean).join(' · ')}</span>
                  </span>
                  <span className="flex flex-col items-end gap-1">
                    <Pill tone="info">{row.state_label}</Pill>
                    {row.since && <span className="text-caption text-fg-muted">{t('delivery_since', { time: formatTime(row.since) })}</span>}
                  </span>
                </li>
              ))}
            </ul>
          </Card>
        </Section>
      </div>
      {data.reasons.length > 0 && (
        <Section title={t('delivery_reasons')}>
          <Card>
            <dl className="divide-y divide-line">
              {data.reasons.map((row) => (
                <Row key={row.reason} label={row.label} value={row.count} />
              ))}
            </dl>
          </Card>
        </Section>
      )}
    </div>
  );
}
