'use client';

import { useReducer, useState, type FormEvent } from 'react';
import { Plus } from 'lucide-react';
import { Button, Card, cx, Field, fieldClass, FormError, Pill, Section, Switch } from '@rizqim/ui';
import { circleShape, editorReducer, initialEditor, parseGeometry, shapesToGeometry, type Shape } from '@rizqim/ui/polygon';
import { useChangeZone, useZones, type FleetZone, type ZoneInput } from '@/lib/api/delivery';
import { errorText, fieldError } from '@/lib/errors';
import type { MapConfig } from '@/lib/map';
import { useT } from '../I18nProvider';
import { LoadState } from './LoadState';
import { TariffCard } from './TariffCard';
import { ZoneMap } from './ZoneMap';

const shapesOf = (zone: FleetZone): Shape[] =>
  zone.geometry ? (parseGeometry(zone.geometry) ?? []) : zone.center_lat !== null && zone.center_lng !== null && zone.radius_m !== null ? [circleShape([zone.center_lat, zone.center_lng], zone.radius_m)] : [];

// Hudud va tarif: where RIZQIM's couriers work and what a delivery costs there. App\Domain\Fleet\FleetZones checks and writes it;
// a change is in force from the next order on.
export function ZonesPanel({ canManage, tiles, onDone }: { canManage: boolean; tiles: MapConfig; onDone: (message: string) => void }) {
  const t = useT();
  const zones = useZones();
  // 'new': a zone being drawn; null: none is chosen
  const [chosen, setChosen] = useState<number | 'new' | null>(null);
  const [name, setName] = useState('');
  const [editor, dispatch] = useReducer(editorReducer, undefined, () => initialEditor());
  // The shape as it was loaded: a zone whose shape nobody touched keeps the one it has (a circle stays a circle)
  const [loaded, setLoaded] = useState<Shape[]>([]);
  const change = useChangeZone();
  const toggle = useChangeZone();

  if (!zones.data) return <LoadState query={zones} />;
  const zone = zones.data.find((row) => row.id === chosen);

  const choose = (next: FleetZone | 'new') => {
    const shapes = next === 'new' ? [] : shapesOf(next);
    change.reset();
    toggle.reset();
    setChosen(next === 'new' ? 'new' : next.id);
    setName(next === 'new' ? '' : next.name);
    setLoaded(shapes);
    dispatch({ type: 'load', shapes, drawing: next === 'new' });
  };

  const drawing = editor.drawing !== null;
  const reshaped = editor.shapes !== loaded;
  const geometry = drawing ? null : shapesToGeometry(editor.shapes);
  const savable = !drawing && name.trim() !== '' && (reshaped ? geometry !== null : zone !== undefined && name.trim() !== zone.name);

  const save = (event: FormEvent) => {
    event.preventDefault();
    if (!savable || change.isPending) return;
    const shape: Omit<ZoneInput, 'name'> =
      reshaped && geometry ? { geometry } : zone?.geometry ? { geometry: zone.geometry } : { center_lat: zone?.center_lat ?? undefined, center_lng: zone?.center_lng ?? undefined, radius_m: zone?.radius_m ?? undefined };
    const input = { name: name.trim(), ...shape };
    change.mutate(zone ? { kind: 'update', id: zone.id, input } : { kind: 'create', input }, {
      onSuccess: (answer) => {
        const saved = zone ? answer.zones.find((row) => row.id === zone.id) : answer.zones.reduce((last, row) => (row.id > last.id ? row : last));
        if (saved) choose(saved);
        onDone(answer.overlaps?.length ? t('delivery_savedOver', { names: answer.overlaps.map((name) => `«${name}»`).join(', ') }) : t('delivery_saved'));
      },
    });
  };

  const shapeError = fieldError(change.error, 'geometry');
  const nameError = fieldError(change.error, 'name');

  return (
    <div className="grid items-start gap-4 lg:grid-cols-[22rem_minmax(0,1fr)]">
      <div className="flex flex-col gap-4">
        <Section title={t('delivery_zones')}>
          <Card padded={false}>
            {zones.data.length === 0 && <p className="p-4 text-footnote text-fg-muted">{t('delivery_zonesEmpty')}</p>}
            <ul aria-label={t('delivery_zones')} className="divide-y divide-line">
              {zones.data.map((row) => (
                <li key={row.id} className={cx('flex items-center gap-2 pr-3', row.id === chosen && 'bg-brand-soft')}>
                  <button
                    type="button"
                    aria-pressed={row.id === chosen}
                    onClick={() => choose(row)}
                    className="flex min-h-14 min-w-0 flex-1 flex-col justify-center px-4 py-2 text-left focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand"
                  >
                    <span className="break-words text-body font-bold text-fg">{row.name}</span>
                    <span className="text-footnote text-fg-muted">
                      {[t(row.is_open ? 'delivery_zoneOpen' : 'delivery_zoneClosed'), t('delivery_zoneCouriers', { count: row.couriers })].join(' · ')}
                    </span>
                  </button>
                  {row.tariffs.length === 0 ? (
                    <Pill tone="warning">{t('delivery_zoneNoTariff')}</Pill>
                  ) : (
                    canManage && (
                      <Switch
                        checked={row.is_open}
                        disabled={toggle.isPending}
                        label={t('delivery_zoneSwitch', { name: row.name })}
                        onChange={(is_open) => toggle.mutate({ kind: 'open', id: row.id, is_open }, { onSuccess: () => onDone(t('delivery_saved')) })}
                      />
                    )
                  )}
                </li>
              ))}
            </ul>
          </Card>
        </Section>
        <FormError message={toggle.error ? errorText(toggle.error, t) : null} />
        {canManage && chosen !== 'new' && (
          <Button variant="secondary" icon={Plus} onClick={() => choose('new')}>
            {t('delivery_zoneAdd')}
          </Button>
        )}
        {zone && <TariffCard key={zone.id} zone={zone} canManage={canManage} onDone={onDone} />}
      </div>

      <div className="flex min-w-0 flex-col gap-3">
        {canManage && chosen !== null && (
          <Card>
            <form onSubmit={save} aria-label={zone?.name ?? t('delivery_zoneNew')} className="flex flex-col gap-3">
              <div className="flex flex-wrap items-end gap-2">
                <Field label={t('delivery_zoneName')} error={nameError} className="min-w-48 flex-1">
                  {(control) => <input {...control} required maxLength={100} autoComplete="off" className={fieldClass} value={name} onChange={(event) => setName(event.target.value)} />}
                </Field>
                {drawing ? (
                  <>
                    <Button variant="secondary" disabled={editor.shapes[0] === undefined || editor.shapes[0].outer.length === 0} onClick={() => dispatch({ type: 'undo' })}>
                      {t('delivery_drawUndo')}
                    </Button>
                    <Button variant="secondary" disabled={(editor.shapes[0]?.outer.length ?? 0) < 3} onClick={() => dispatch({ type: 'finish' })}>
                      {t('delivery_drawFinish')}
                    </Button>
                  </>
                ) : (
                  <Button variant="secondary" onClick={() => dispatch({ type: 'load', shapes: [], drawing: true })}>
                    {t('delivery_drawAgain')}
                  </Button>
                )}
                <Button type="submit" loading={change.isPending} disabled={!savable}>
                  {t('save')}
                </Button>
              </div>
              <p className="text-footnote text-fg-muted">{t(drawing ? 'delivery_drawHint' : 'delivery_editHint')}</p>
              <FormError message={shapeError ?? (change.error && !nameError ? errorText(change.error, t) : null)} />
            </form>
          </Card>
        )}
        <ZoneMap
          tiles={tiles}
          pointTitle={(n) => t('delivery_vertex', { n })}
          branches={[]}
          zones={zones.data.map((row) => ({ id: row.id, name: row.name, active: row.is_open, shapes: shapesOf(row) }))}
          selectedId={zone?.id ?? null}
          editor={canManage && chosen !== null ? editor : null}
          dispatch={dispatch}
          onSelectZone={(id) => {
            const row = zones.data.find((one) => one.id === id);
            if (row) choose(row);
          }}
        />
      </div>
    </div>
  );
}
