import { draftAt } from '../photo/draft';
import { NO_EDITS, type Edits } from './check';

export const menuDraft = draftAt<Edits>('rz_menu_photo', NO_EDITS);
