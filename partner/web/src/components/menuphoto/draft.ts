import { draftAt } from '../photo/draft';
import { NO_EDITS, type Edits } from './check';

// The store has one open import; what somebody corrected in it is theirs, also when two people use one computer
export const menuDraft = (userId: number | null) => draftAt<Edits>(`rz_menu_photo:${userId ?? 0}`, NO_EDITS);
