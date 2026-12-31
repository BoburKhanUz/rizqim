'use client';

import { useState } from 'react';
import Link from 'next/link';
import { Camera, Plus } from 'lucide-react';
import { buttonClasses, PageHeader, Tabs } from '@rizqim/ui';
import { useOwnerProducts } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { MenuPhotoOffer, MenuPhotoOpen, useMenuPhotoDone } from '../menuphoto/MenuPhotoNotice';
import { useFeature } from '../photo/hooks';
import { useMenuAccess } from './access';
import { ModifierGroupList } from './ModifierGroupList';
import { ProductList } from './ProductList';

type MenuTab = 'products' | 'groups';

// Menyu: taomlar va modifikator guruhlari (docs/MENU.md). Tahrirlash alohida sahifalarda: /menu/{id}, /menu/groups/{id}.
export function MenuView() {
  const { t } = useI18n();
  const access = useMenuAccess();
  const [tab, setTab] = useState<MenuTab>('products');
  const canManage = access.can('menu.manage');
  const photos = useFeature('menu_photo', canManage).data === true;
  const products = useOwnerProducts();
  // Nothing on the menu yet: the offer below has both ways to begin
  const offer = photos && products.data?.length === 0;
  const byPhoto = photos && tab === 'products';
  const done = useMenuPhotoDone();

  const add = (
    <Link href={tab === 'products' ? '/menu/new' : '/menu/groups/new'} className={buttonClasses({ variant: 'primary', className: byPhoto ? 'flex-auto max-sm:px-2' : undefined })}>
      <Plus aria-hidden="true" className="size-[18px]" />
      {tab === 'products' ? t('menu_add_product') : t('menu_add_group')}
    </Link>
  );
  const both = (
    <div className="flex flex-wrap gap-2 max-sm:w-full">
      <Link href="/menu/photo" className={buttonClasses({ variant: 'secondary', className: 'flex-auto bg-surface! px-3 max-sm:px-2' })}>
        <Camera aria-hidden="true" className="size-[18px] shrink-0" />
        {t('ph_start')}
      </Link>
      {add}
    </div>
  );
  const header = <PageHeader title={t('nav_menu')} subtitle={t('menu_subtitle')} action={canManage && !(offer && tab === 'products') && (byPhoto ? both : add)} />;

  return (
    <>
      {/* With two buttons a phone has no room for the words under the title; what the page is for is seen below */}
      {photos ? <div className="max-sm:[&_header_p]:hidden">{header}</div> : header}
      {done}
      {photos && <MenuPhotoOpen />}
      <Tabs
        idPrefix="menu"
        label={t('menu_sections')}
        value={tab}
        onChange={setTab}
        tabs={[
          { id: 'products', label: t('menu_tab_products') },
          { id: 'groups', label: t('menu_tab_groups') },
        ]}
      />
      <div role="tabpanel" id={`menu-panel-${tab}`} aria-labelledby={`menu-tab-${tab}`}>
        {tab === 'products' ? <ProductList canManage={canManage} offer={offer ? <MenuPhotoOffer /> : undefined} /> : <ModifierGroupList canManage={canManage} />}
      </div>
    </>
  );
}
