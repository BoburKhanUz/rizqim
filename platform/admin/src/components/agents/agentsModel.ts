import type { PillTone } from '@rizqim/ui';
import type { Agent, AgentContract, PayListRow } from '@/lib/api/agents';
import { dayMonth } from '@/lib/format';
import { uzs } from '../finance/financeModel';

export const AGENT_TONE: Record<Agent['state'], PillTone> = { active: 'success', invited: 'info', blocked: 'danger' };

// A masked phone is shown, never called
export const isWhole = (phone: string | null): phone is string => phone !== null && !phone.includes('*');

export const CONTRACT_TONE: Record<AgentContract['state'], PillTone> = { running: 'success', ahead: 'info', ended: 'neutral', cancelled: 'neutral' };

export const LIST_TONE: Record<PayListRow['state'], PillTone> = { pending: 'warning', approved: 'success', rejected: 'neutral' };

// "7 777": a sum in a table whose head says what it is in
export const bare = (value: string): string => uzs(value).replace(/\sso'm$/, '');

// "+2 500 so'm"
export const signed = (value: string): string => `${Number(value) > 0 ? '+' : ''}${uzs(value)}`;

// "7,77": as people write it
export const percent = (value: string): string => String(Number(value)).replace('.', ',');

// "11-yanvar 2027"
export const wholeDay = (value: string): string => `${dayMonth(value)} ${value.slice(0, 4)}`;

export const contractDays = ({ starts_on, ends_on, state }: Pick<AgentContract, 'starts_on' | 'ends_on' | 'state'>): string => (state === 'cancelled' || !ends_on ? wholeDay(starts_on) : `${wholeDay(starts_on)} – ${wholeDay(ends_on)}`);
