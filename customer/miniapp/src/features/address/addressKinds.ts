import { CHECKOUT_MESSAGES } from '../../lib/checkoutMessages';

export type AddressKind = 'home' | 'work' | 'other';

// The kinds an address is named by in one tap, by the phrase that names it
export const ADDRESS_KINDS = [
  { kind: 'home', key: 'cartAddressHome' },
  { kind: 'work', key: 'cartAddressWork' },
  { kind: 'other', key: 'cartAddressOther' },
] as const;

// The kind a saved address was named by, in whatever language that was; null: a name of the person's own.
export function addressKindOf(title: string): AddressKind | null {
  const name = title.trim().toLowerCase();
  return ADDRESS_KINDS.find(({ key }) => Object.values(CHECKOUT_MESSAGES).some((texts) => texts[key].toLowerCase() === name))?.kind ?? null;
}
