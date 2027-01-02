import type { Metadata } from 'next';
import { AgentsView } from '@/components/agents/AgentsView';
import { mapConfig } from '@/lib/config';

export const metadata: Metadata = { title: 'Agentlar' };

// The map's address is read when a request arrives, never at build time (lib/config.ts)
export const dynamic = 'force-dynamic';

// Agentlar: RIZQIM's field agents and the places they bring. A place by its link: ?tab=places&place=<uuid>
export default function Page() {
  return <AgentsView tiles={mapConfig()} />;
}
