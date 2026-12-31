import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { BottomNav } from '../components/navigation/BottomNav';
import { getNavItems } from '../components/navigation/navItems';
import PhoneVerificationModal from '../components/PhoneVerificationModal';
import { ReplaceCartDialog } from '../components/catalog/ReplaceCartDialog';
import type { PendingCartItem } from '../store/cartStore';
import { useLanguageStore } from '../store/languageStore';
import api from '../services/api';

// One language at a time: nothing Russian in the English app, nothing Uzbek in the Russian one
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const said = () => `${document.body.textContent} ${[...document.querySelectorAll('[aria-label]')].map((element) => element.getAttribute('aria-label')).join(' ')}`;
const pending = { item: { id: 'v', name: '#', price: 1, quantity: 1 }, storeInfo: { name: '#', address: '#' } } as unknown as PendingCartItem;

beforeEach(() => {
  vi.mocked(api.post).mockResolvedValue({ data: { success: true } });
});

describe.each([
  ['en', /[А-Яа-яЁё]|Asosiy|oshxona|restoran|raqam|yuborildi/],
  ['ru', /Asosiy|oshxona|restoran|raqam|yuborildi|Other|phone/],
] as const)('%s', (language, foreign) => {
  beforeEach(() => useLanguageStore.setState({ language }));

  it('the question about another store\'s cart', () => {
    render(<ReplaceCartDialog pending={pending} onClose={() => {}} />);
    expect(screen.getAllByRole('button')).toHaveLength(2);
    expect(said()).not.toMatch(foreign);
  });

  it('the name of the tab bar', () => {
    render(
      <QueryClientProvider client={new QueryClient()}>
        <MemoryRouter>
          <BottomNav items={getNavItems('customer')} />
        </MemoryRouter>
      </QueryClientProvider>,
    );
    expect(screen.getByRole('navigation').getAttribute('aria-label')).not.toMatch(foreign);
  });

  it.each([true, false])('the phone number and its code (changing it: %s)', async (change) => {
    render(<PhoneVerificationModal initialPhone="901234567" onVerified={() => {}} onClose={change ? () => {} : undefined} />);
    expect(said()).not.toMatch(foreign);
    fireEvent.submit(screen.getByRole('textbox').closest('form') as HTMLFormElement);
    await screen.findByPlaceholderText('123456');
    expect(said()).not.toMatch(foreign);
  });
});
