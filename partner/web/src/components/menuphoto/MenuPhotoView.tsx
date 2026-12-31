'use client';

import { useMemo } from 'react';
import { useAccess } from '../AuthProvider';
import { PhotoFlow } from '../photo/PhotoFlow';
import { useFeature } from '../photo/hooks';
import { useMenuAccess } from '../menu/access';
import { MENU_PHOTO, type ApplyResult, type MenuImport } from './api';
import { Checking } from './Checking';
import { menuDraft } from './draft';

const resultOf = (current: MenuImport): ApplyResult | null => current.result;

// /menu/photo: entering the menu from photos of the paper one
export function MenuPhotoView() {
  const access = useMenuAccess();
  const canManage = access.can('menu.manage');
  const on = useFeature('menu_photo', canManage);
  const userId = useAccess()?.userId ?? null;
  const draft = useMemo(() => menuDraft(userId), [userId]);
  return (
    <PhotoFlow
      kind={MENU_PHOTO}
      draft={draft}
      on={!access.isPending && !canManage ? false : on.data}
      failed={on.isError && on.data === undefined ? on : null}
      resultOf={resultOf}
      Check={Checking}
    />
  );
}
