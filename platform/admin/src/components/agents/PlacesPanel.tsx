'use client';

import { useSearchParams } from 'next/navigation';
import { ClipboardCheck, MapPin } from 'lucide-react';
import { Card, cx, EmptyState, Pill } from '@rizqim/ui';
import { usePlaceQueue, type PlaceQueue } from '@/lib/api/agents';
import { when } from '@/lib/format';
import type { MapConfig } from '@/lib/map';
import { CHIP, chipTone } from '../chip';
import { LoadState } from '../delivery/LoadState';
import { useT } from '../I18nProvider';
import { PlaceCard } from './PlaceCard';

const QUEUES = ['check', 'unassigned'] as const;

const addressOf = (queue: PlaceQueue, place?: string) => `/agents?tab=places${queue === 'check' ? '' : `&queue=${queue}`}${place ? `&place=${place}` : ''}`;

// Yangi joylar: the two lists of places, and the one that is open beside them; on a phone in their stead
export function PlacesPanel({ canManage, tiles, onDone }: { canManage: boolean; tiles: MapConfig; onDone: (message: string | null) => void }) {
  const t = useT();
  const address = useSearchParams();
  const queue: PlaceQueue = address.get('queue') === 'unassigned' ? 'unassigned' : 'check';
  const open = address.get('place');
  const places = usePlaceQueue(queue);
  const rows = places.data?.places ?? [];

  const go = (place?: string) => {
    window.history[place && !open ? 'pushState' : 'replaceState'](null, '', addressOf(queue, place));
    window.scrollTo(0, 0);
  };

  return (
    <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(16rem,1fr)_minmax(0,2.4fr)]">
      <div className={cx('flex min-w-0 flex-col gap-3', open && 'max-lg:hidden')}>
        <div role="group" aria-label={t('agents_queues')} className="flex flex-wrap gap-2">
          {QUEUES.map((id) => (
            <button
              key={id}
              type="button"
              aria-pressed={queue === id}
              className={cx(CHIP, chipTone(queue === id))}
              onClick={() => {
                onDone(null);
                window.history.replaceState(null, '', addressOf(id));
              }}
            >
              {places.data ? t('agents_count', { label: t(`agents_queue_${id}`), count: places.data.counts[id] }) : t(`agents_queue_${id}`)}
            </button>
          ))}
        </div>
        {!places.data ? (
          <LoadState query={places} />
        ) : rows.length === 0 ? (
          <EmptyState icon={ClipboardCheck} title={t(`agents_queueEmpty_${queue}`)} text={t(`agents_queueText_${queue}`)} />
        ) : (
          <Card padded={false} className="overflow-hidden">
            <ul aria-label={t(`agents_queue_${queue}`)} className="divide-y divide-line">
              {rows.map((row) => (
                <li key={row.uuid}>
                  <button
                    type="button"
                    aria-current={open === row.uuid || undefined}
                    onClick={() => {
                      onDone(null);
                      go(row.uuid);
                    }}
                    className={cx('flex min-h-14 w-full flex-col gap-1 px-4 py-3 text-left focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand', open === row.uuid ? 'bg-brand-soft' : 'hover:bg-surface-2')}
                  >
                    <span className="flex w-full items-baseline justify-between gap-3">
                      <span className="text-body font-bold text-fg [overflow-wrap:anywhere]">{row.name}</span>
                      <span className="shrink-0 text-footnote text-fg-muted">{when(row.submitted_at, '')}</span>
                    </span>
                    <span className="text-footnote text-fg-muted">{[row.agent.name, row.district].filter(Boolean).join(', ')}</span>
                    {(row.warnings > 0 || queue === 'unassigned') && (
                      <span className="flex flex-wrap gap-1.5 pt-0.5">
                        {queue === 'unassigned' && <Pill tone="neutral">{row.step_label}</Pill>}
                        {row.warnings > 0 && <Pill tone="warning">{t('agents_warnings', { count: row.warnings })}</Pill>}
                      </span>
                    )}
                  </button>
                </li>
              ))}
            </ul>
          </Card>
        )}
      </div>
      <div className={cx('min-w-0', !open && 'max-lg:hidden')}>
        {open ? (
          <PlaceCard
            key={open}
            uuid={open}
            canManage={canManage}
            tiles={tiles}
            onBack={() => go()}
            onDone={(message) => {
              onDone(message);
              go();
            }}
          />
        ) : (
          rows.length > 0 && (
            <Card>
              <EmptyState icon={MapPin} title={t('agents_pick')} text={t('agents_pickText')} />
            </Card>
          )
        )}
      </div>
    </div>
  );
}
