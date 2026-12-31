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

// People write the name themselves too: "Uyi", "Uy manzil", "Ishxonam", "Мой дом". With a number after it, it is still that
const HOME = /^(?:(?:mening )?uy(?:i|im|imiz)?(?: manzil(?:i|im|imiz)?)?|(?:менинг )?уй(?:и|им|имиз)?(?: манзил(?:и|им|имиз)?)?|(?:мой |наш )?дом|(?:my )?(?:home|house))(?: \d+)?$/;
const WORK = /^(?:(?:mening )?ish(?:i|im|xona|xonam|xonasi|xonamiz)?(?: (?:joyi?|joyim|manzil|manzili|manzilim))?|(?:менинг )?иш(?:и|им|хона|хонам|хонаси)?(?: жойи?м?)?|(?:моя )?работа|на работе|офис|ofis(?:im)?|(?:my )?(?:work|office))(?: \d+)?$/;

// Whether a saved address is the home, the work or neither, by its name: for the picture beside it
export function addressPlaceOf(title: string): AddressKind {
  const name = title.trim().toLowerCase().replace(/\s+/g, ' ');
  return HOME.test(name) ? 'home' : WORK.test(name) ? 'work' : (addressKindOf(title) ?? 'other');
}
