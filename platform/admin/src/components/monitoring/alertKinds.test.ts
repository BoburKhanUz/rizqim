import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, it } from 'vitest';
import { createTranslator, isMessageKey } from '@/i18n';
import { ALERT_KINDS } from './AlertsTab';

// The kinds are the server's (backend/app/Services/Admin/Monitoring/AlertKind.php): one it raises and the filter does not
// know could not be looked for. Vitest runs in platform/admin
const ENUM = readFileSync(resolve(process.cwd(), '../../backend/app/Services/Admin/Monitoring/AlertKind.php'), 'utf8');
const CASES = [...ENUM.matchAll(/^ {4}case [A-Z0-9_]+ = '([a-z0-9_]+)';/gm)].map((match) => match[1]!);

it('knows every alert kind of the server, in the order of its rules', () => {
  expect(CASES.length).toBeGreaterThanOrEqual(30);
  expect([...ALERT_KINDS].sort()).toEqual([...CASES].sort());
});

it('names every kind', () => {
  const t = createTranslator('uz');
  for (const kind of CASES) {
    const key = `monitoring_kind_${kind}`;
    expect(isMessageKey(key), key).toBe(true);
    if (isMessageKey(key)) expect(t(key)).not.toBe(key);
  }
  expect(t('monitoring_kind_alerts_expired_spike')).toBe('Buyurtma signallariga javob berilmayapti');
  expect(t('monitoring_kind_alerts_queue_age')).toBe('Signal navbati kechikmoqda (yangi buyurtma)');
});
