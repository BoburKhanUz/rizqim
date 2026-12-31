import { readStored, writeStored } from '@/lib/storage';

// The corrections of the import that is being checked, kept in this browser until it is applied or thrown away: a reload, a call or
// a flat battery does not take them. One import at a time under one key.
export interface Draft<Edits> {
  id: () => number | null;
  read: (id: number) => Edits;
  keep: (id: number, edits: Edits) => void;
  forget: () => void;
}

export function draftAt<Edits extends object>(key: string, none: Edits): Draft<Edits> {
  const kept = (): { id: number; edits: Edits } | null => {
    try {
      const found = JSON.parse(readStored(key) ?? 'null') as { id?: unknown; edits?: Partial<Edits> } | null;
      return found && typeof found.id === 'number' ? { id: found.id, edits: { ...none, ...found.edits } } : null;
    } catch {
      return null;
    }
  };
  return {
    id: () => kept()?.id ?? null,
    read: (id) => {
      const found = kept();
      return found?.id === id ? found.edits : none;
    },
    keep: (id, edits) => writeStored(key, JSON.stringify({ id, edits })),
    forget: () => writeStored(key, null),
  };
}
