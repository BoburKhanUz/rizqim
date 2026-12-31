import type { Metadata } from 'next';
import { MenuPhotoView } from '@/components/menuphoto/MenuPhotoView';

export const metadata: Metadata = { title: 'Rasmdan kiritish' };

export default function Page() {
  return <MenuPhotoView />;
}
