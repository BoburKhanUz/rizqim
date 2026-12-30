import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';
import type { ComponentProps } from 'react';
import { makeStaffOrder } from '../../test/staffOrdersApi';
import { StaffOrderCard } from './StaffOrderCard';

// Delivery stage 2: the one line that says whose turn it is to bring an order of a store that chose RIZQIM's couriers

vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

type Order = ReturnType<typeof makeStaffOrder>;

const show = (overrides: Partial<Order>) => {
  const props = { order: makeStaffOrder({ type: 'delivery', ...overrides }), now: Date.now(), couriers: [], busy: false, onAction: vi.fn(), onCancel: vi.fn(), onPickCourier: vi.fn() };
  render(
    <MemoryRouter>
      <StaffOrderCard {...(props as unknown as ComponentProps<typeof StaffOrderCard>)} />
    </MemoryRouter>,
  );
};
const fleet = (state: string, name: string | null = null, phone: string | null = null) => ({ state, text: '', name, phone });

describe('StaffOrderCard: a RIZQIM courier', () => {
  it('is being looked for', () => {
    show({ status: 'preparing', fleet: fleet('searching') });
    expect(screen.getByText('RIZQIM kuryeri qidirilmoqda')).toBeInTheDocument();
  });

  it('is named once, in place of the courier of the store', () => {
    show({ status: 'courier_assigned', courier: { id: 9, name: 'Jasur', phone: '+998935550011' }, fleet: fleet('found', 'Jasur', '+998935550011') });
    expect(screen.getByText('RIZQIM kuryeri: Jasur, +998935550011')).toBeInTheDocument();
    expect(screen.getAllByText(/Jasur/)).toHaveLength(1);
  });

  it('was not found: the store brings it, with the phone', () => {
    show({ status: 'ready', customer: { name: 'Aziz', phone: '+998901234567' }, fleet: fleet('yours') });
    expect(screen.getByText("Kuryer topilmadi, o'zingiz yetkazing: +998901234567")).toBeInTheDocument();
  });

  it('is not spoken of in any other store', () => {
    show({ status: 'courier_assigned', courier: { id: 9, name: 'Jasur', phone: null } });
    expect(screen.queryByText(/RIZQIM/)).not.toBeInTheDocument();
    expect(screen.getByText('Jasur')).toBeInTheDocument();
  });
});
