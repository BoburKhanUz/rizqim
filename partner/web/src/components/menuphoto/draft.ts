import { readStored, writeStored } from '@/lib/storage';
import { NO_EDITS, type Edits } from './check';

// The corrections of the import that is being checked, kept in this browser until it is on the menu or thrown away: a reload, a
// call or a flat battery does not take them. One at a time, as a store has one open import.
const KEY = 'rz_menu_photo';

function read(): { id: number; edits: Edits } | null {
  try {
    const kept = JSON.parse(readStored(KEY) ?? 'null') as { id?: unknown; edits?: Partial<Edits> } | null;
    return kept && typeof kept.id === 'number' ? { id: kept.id, edits: { ...NO_EDITS, ...kept.edits } } : null;
  } catch {
    return null;
  }
}

export const keptImportId = (): number | null => read()?.id ?? null;

export const readEdits = (id: number): Edits => {
  const kept = read();
  return kept?.id === id ? kept.edits : NO_EDITS;
};

export const keepEdits = (id: number, edits: Edits): void => writeStored(KEY, JSON.stringify({ id, edits }));

export const forgetEdits = (): void => writeStored(KEY, null);
