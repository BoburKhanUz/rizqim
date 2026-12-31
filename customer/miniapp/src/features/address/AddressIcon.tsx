import { createElement } from 'react';
import { BriefcaseBusiness, House, MapPin } from 'lucide-react';
import { addressPlaceOf } from './addressKinds';

const ICONS = { home: House, work: BriefcaseBusiness, other: MapPin };

// The house, the briefcase or the pin of a saved address, by its name
export function AddressIcon({ title, className }: { title: string; className?: string }) {
  return createElement(ICONS[addressPlaceOf(title)], { 'aria-hidden': true, className });
}
