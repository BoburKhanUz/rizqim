import { readStored, writeStored } from '@/lib/storage';
import { draftAt } from '../photo/draft';
import { NO_EDITS, type Edits } from './check';

// Each person has an open import of their own in each branch, also two people at one computer
export const stockDraft = (userId: number | null, branchId: number | null) => draftAt<Edits>(`rz_stock_photo:${userId ?? 0}:${branchId ?? 0}`, NO_EDITS);

// The expense the photos of the last import were taken for: the server ties the two and does not tell. When these photos are given
// up for new ones, the new ones are for the same money.
const TIE = 'rz_stock_photo_expense';
export const tie = (id: number, expense: string): void => writeStored(TIE, `${id}|${expense}`);
export function expenseOf(id: number): string | null {
  const [of, expense] = (readStored(TIE) ?? '').split('|');
  return expense && of === String(id) ? expense : null;
}
