import type { PillTone } from '@rizqim/ui';
import type { Agent } from '@/lib/api/agents';

export const AGENT_TONE: Record<Agent['state'], PillTone> = { active: 'success', invited: 'info', blocked: 'danger' };

// A masked phone is shown, never called
export const isWhole = (phone: string | null): phone is string => phone !== null && !phone.includes('*');
