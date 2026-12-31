import { draftAt } from '../photo/draft';
import { NO_EDITS, type Edits } from './check';

// A branch has an open import of its own
export const stockDraft = (branchId: number | null) => draftAt<Edits>(`rz_stock_photo:${branchId ?? 0}`, NO_EDITS);
