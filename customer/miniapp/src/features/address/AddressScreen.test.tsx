import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../../components/ui/MainButtonHost';
import { useLanguageStore } from '../../store/languageStore';
import type { Address } from '../../store/useAddressStore';
import { AddressScreen } from './AddressScreen';
import { AddressIcon } from './AddressIcon';
import { addressKindOf } from './addressKinds';
import type { AddressLocationValue } from './types';

let change: (value: Partial<AddressLocationValue>) => void;
vi.mock('./AddressLocationField', () => ({
  default: ({ onChange }: { onChange: typeof change }) => {
    change = onChange;
    return null;
  },
}));

const SAVED: Address = { id: 3, title: 'Onamnikida', address: 'Navoiy 3', lat: 41.28, lng: 69.22, is_default: false, apartment: '7' };
const onSave = vi.fn();
const show = (address: Address | null, point: { lat: number; lng: number } | null) => render(
  <>
    <AddressScreen address={address} point={point} fallbackCenter={null} onSave={onSave} onBack={() => {}} />
    <MainButtonHost />
  </>,
);
const button = () => within(screen.getByTestId('main-button')).getByRole('button');

beforeEach(() => onSave.mockReset());
afterEach(() => useLanguageStore.setState({ language: 'uz' }));

describe('AddressScreen', () => {
  it('saves only an address that is on the map and in words, and says what is missing', () => {
    show(null, null);
    expect(button()).toBeDisabled();
    act(() => change({ lat: 41.3, lng: 69.3 }));
    expect(button()).toBeDisabled(); // the courier reads the words
    fireEvent.click(button());
    expect(onSave).not.toHaveBeenCalled();

    act(() => change({ address: '  Bobur 9 ' }));
    expect(button()).toBeEnabled();
    expect(button()).toHaveTextContent('Manzilni saqlash');
    fireEvent.click(button());
    expect(onSave).toHaveBeenCalledWith({ title: 'Yangi manzil', address: 'Bobur 9', lat: 41.3, lng: 69.3, apartment: '', floor: '' });
  });

  it("keeps a saved address's own name unless a kind is picked", () => {
    show(SAVED, { lat: 41.28, lng: 69.22 });
    for (const kind of ['Uy', 'Ish', 'Boshqa']) expect(screen.getByRole('radio', { name: kind })).not.toBeChecked();
    fireEvent.click(button());
    expect(onSave).toHaveBeenLastCalledWith(expect.objectContaining({ title: 'Onamnikida', apartment: '7' }));
  });

  it('knows the kind whatever language it was named in', () => {
    expect(addressKindOf(' uy ')).toBe('home');
    expect(addressKindOf('Дом')).toBe('home');
    expect(addressKindOf('Work')).toBe('work');
    expect(addressKindOf('Onamnikida')).toBeNull();
  });

  it.each([
    ['house', ['Uy', 'uyi', 'UYIM', 'Uyimiz', ' Uy manzil ', 'Uy manzili', 'Uy manzilim', 'Mening uyim', 'Uy 2', 'Уй', 'Уйим', 'Дом', 'мой дом', 'Home', 'My home']],
    ['briefcase-business', ['Ish', 'ishim', 'Ishxona', 'Ishxonam', 'Ish joyi', 'Ish joyim', 'Ofis', 'Иш', 'Ишхона', 'Работа', 'Моя работа', 'Офис', 'Work', 'Office']],
    ['map-pin', ['Onamnikida', 'Kocha Asosiy', 'Uygur', 'Ishonch', "Uyg'ur mahallasi", 'Домодедово', 'Boshqa', 'Homeland', '']],
  ])('draws %s for a name that says so', (icon, titles) => {
    for (const title of titles) {
      const { container, unmount } = render(<AddressIcon title={title} />);
      expect(container.querySelector('svg')?.getAttribute('class'), title).toContain(`lucide-${icon}`);
      unmount();
    }
  });
});
