import { getOrderStatusLook } from '@rizqim/ui';
import { describe, expect, it } from 'vitest';
import { STAFF_STATUS_LABELS, statusLabel } from '../i18n/messages';
import type { OrderStatus } from '../types';
import {
  CANCELABLE_STATUSES,
  FINISHED_STATUSES,
  GROUP_STATUSES,
  getOrderActions,
  lesserStep,
  isStoreNews,
  isCancellation,
  isFinishedStatus,
  isOpenStatus,
  isOrderStatus,
  isPosChannel,
  OPEN_STATUSES,
  ORDER_STATUSES,
  STATUS_GROUPS,
  STATUS_TONE,
  statusGroup,
  statusTone,
} from './status';

describe('the status list', () => {
  it('has every value of App\\Enums\\OrderStatus once', () => {
    expect([...ORDER_STATUSES].sort()).toEqual(
      ['accepted', 'canceled', 'courier_assigned', 'delivered', 'delivery', 'new', 'on_the_way', 'preparing', 'ready', 'refunded', 'rejected'],
    );
  });

  it('splits into open and finished, with nothing in both and nothing left over', () => {
    expect([...OPEN_STATUSES, ...FINISHED_STATUSES].sort()).toEqual([...ORDER_STATUSES].sort());
    expect(isOpenStatus('preparing')).toBe(true);
    expect(isOpenStatus('delivered')).toBe(false);
    expect(isFinishedStatus('refunded')).toBe(true);
    expect(isFinishedStatus('new')).toBe(false);
    // a status the package has never seen is neither
    expect(isOpenStatus('teleported') || isFinishedStatus('teleported')).toBe(false);
    expect(isOrderStatus('teleported')).toBe(false);
  });

  it('knows which statuses staff can still cancel from the kitchen side', () => {
    expect(CANCELABLE_STATUSES).toEqual(['accepted', 'preparing', 'ready']);
    expect(isCancellation('canceled')).toBe(true);
    expect(isCancellation('rejected')).toBe(true);
    expect(isCancellation('delivered')).toBe(false);
  });
});

describe('colour groups', () => {
  it('gives each status the same tone @rizqim/ui draws its badge with', () => {
    for (const status of ORDER_STATUSES) {
      expect(STATUS_TONE[status], status).toBe(getOrderStatusLook(status).tone);
    }
  });

  it('is neutral for a status it does not know', () => {
    expect(statusTone('teleported')).toBe('neutral');
    expect(getOrderStatusLook('teleported').tone).toBe('neutral');
  });

  it('puts the statuses in the groups of a live board, each in exactly one', () => {
    const grouped = STATUS_GROUPS.flatMap((group) => GROUP_STATUSES[group]);
    expect([...grouped].sort()).toEqual([...ORDER_STATUSES].sort());
    expect(statusGroup('accepted')).toBe('preparing');
    expect(statusGroup('on_the_way')).toBe('courier');
    expect(statusGroup('delivery')).toBe('courier');
    expect(statusGroup('refunded')).toBe('canceled');
    expect(statusGroup('teleported')).toBeNull();
  });
});

describe('the staff labels', () => {
  it.each(['uz', 'ru', 'en'] as const)('names every status in %s', (language) => {
    for (const status of ORDER_STATUSES) {
      expect(statusLabel(status, language), `${status} in ${language}`).toBeTruthy();
    }
  });

  it('matches what the Mini App printed before the package (staffStatus_*)', () => {
    expect(statusLabel('new', 'uz')).toBe('Yangi');
    expect(statusLabel('courier_assigned', 'uz')).toBe('Kuryer kutilmoqda');
    expect(statusLabel('new', 'ru')).toBe('Новый');
    expect(statusLabel('canceled', 'en')).toBe('Cancelled');
    expect(statusLabel('delivery', 'uz')).toBe(statusLabel('on_the_way', 'uz'));
  });

  it('tells the statuses apart: only the two names of one stage read the same', () => {
    for (const language of ['uz', 'ru', 'en'] as const) {
      const byLabel = new Map<string, OrderStatus[]>();
      for (const status of ORDER_STATUSES) {
        const label = STAFF_STATUS_LABELS[status][language];
        byLabel.set(label, [...(byLabel.get(label) ?? []), status]);
      }
      expect([...byLabel.values()].filter((group) => group.length > 1)).toEqual([['on_the_way', 'delivery']]);
    }
  });

  it('shows a status it does not know as the API sent it', () => {
    expect(statusLabel('teleported', 'uz')).toBe('teleported');
  });
});

describe('the next actions of a role', () => {
  const ids = (order: Parameters<typeof getOrderActions>[0], role: string) => getOrderActions(order, role).map((a) => a.id);

  it('walks a delivery order for the manager from accept to the confirmed delivery', () => {
    expect(ids({ status: 'new', order_type: 'delivery' }, 'manager')).toEqual(['accept', 'reject']);
    expect(ids({ status: 'accepted', order_type: 'delivery' }, 'manager')).toEqual(['start_preparing', 'cancel']);
    expect(ids({ status: 'preparing', order_type: 'delivery' }, 'manager')).toEqual(['mark_ready', 'cancel']);
    expect(ids({ status: 'ready', order_type: 'delivery' }, 'manager')).toEqual(['assign_courier', 'cancel']);
    expect(ids({ status: 'courier_assigned', order_type: 'delivery' }, 'manager')).toEqual(['pick_up']);
    expect(ids({ status: 'on_the_way', order_type: 'delivery' }, 'manager')).toEqual(['confirm_delivery']);
    expect(ids({ status: 'delivery', order_type: 'delivery' }, 'manager')).toEqual(['confirm_delivery']);
  });

  it('lets a ready delivery without a courier go out with whoever may carry it, and only where the server says so', () => {
    expect(ids({ status: 'ready', order_type: 'delivery', can_send_out: true }, 'manager')).toEqual(['send_out', 'assign_courier', 'cancel']);
    expect(getOrderActions({ status: 'ready', order_type: 'delivery', can_send_out: true }, 'manager')[0]).toMatchObject({ to: 'on_the_way', via: 'status', needsCourier: false, needsReason: false });
    for (const can_send_out of [false, undefined]) expect(ids({ status: 'ready', order_type: 'delivery', can_send_out }, 'manager')).toEqual(['assign_courier', 'cancel']);
    expect(ids({ status: 'ready', order_type: 'pickup', can_send_out: true }, 'manager')).toEqual(['hand_over', 'cancel']);
  });

  it('draws one of the two quieter: assigning while no courier is on shift, going oneself while one is', () => {
    const both = getOrderActions({ status: 'ready', order_type: 'delivery', can_send_out: true }, 'manager');
    expect(lesserStep(both, false)).toBe('assign_courier');
    expect(lesserStep(both, true)).toBe('send_out');
    // One of them alone is the next step
    expect(lesserStep(both.filter((one) => one.id !== 'assign_courier'), true)).toBeNull();
    expect(lesserStep(getOrderActions({ status: 'ready', order_type: 'delivery' }, 'manager'), false)).toBeNull();
  });

  it('does not offer to accept an online order nobody has paid yet, and announces it only once it is paid', () => {
    expect(ids({ status: 'new', order_type: 'delivery', awaits_payment: true }, 'manager')).toEqual(['reject']);
    expect(ids({ status: 'new', order_type: 'delivery', awaits_payment: false }, 'manager')).toEqual(['accept', 'reject']);
    const online = { payment_method: 'click', payment_status: 'pending', channel: 'telegram' };
    expect(isStoreNews({ ...online, status: 'new', awaits_payment: true })).toBe(false);
    expect(isStoreNews({ ...online, status: 'accepted', payment_status: 'paid' })).toBe(true);
    expect(isStoreNews({ ...online, status: 'new', payment_status: 'paid' })).toBe(true); // paid after closing: the store decides
    expect(isStoreNews({ status: 'new', payment_method: 'cash', payment_status: 'pending' })).toBe(true);
    // Accepted by a person, or rung up at a till: nothing new
    expect(isStoreNews({ status: 'accepted', payment_method: 'cash', payment_status: 'pending' })).toBe(false);
    expect(isStoreNews({ ...online, status: 'accepted', payment_status: 'paid', channel: 'pos_takeaway' })).toBe(false);
  });

  it('hands a pickup or dine-in order over at the counter instead of assigning a courier', () => {
    expect(ids({ status: 'ready', order_type: 'pickup' }, 'manager')).toEqual(['hand_over', 'cancel']);
    expect(ids({ status: 'ready', order_type: 'dine_in' }, 'owner')).toEqual(['hand_over', 'cancel']);
  });

  it('says what each action needs and where it goes', () => {
    const [accept, reject] = getOrderActions({ status: 'new', order_type: 'delivery' }, 'manager');
    expect(accept).toMatchObject({ to: 'accepted', needsReason: false, needsCourier: false, via: 'status', destructive: false });
    expect(reject).toMatchObject({ to: 'rejected', needsReason: true, destructive: true });
    const [assign, cancel] = getOrderActions({ status: 'ready', order_type: 'delivery' }, 'manager');
    expect(assign).toMatchObject({ to: 'courier_assigned', needsCourier: true, via: 'assign-courier' });
    expect(cancel).toMatchObject({ to: 'canceled', needsReason: true, destructive: true });
  });

  it('gives the owner the manager buttons', () => {
    expect(ids({ status: 'accepted', order_type: 'delivery' }, 'owner')).toEqual(ids({ status: 'accepted', order_type: 'delivery' }, 'manager'));
  });

  it('lets a courier pick up and then complete his own delivery, through /complete', () => {
    expect(ids({ status: 'courier_assigned', order_type: 'delivery' }, 'courier')).toEqual(['pick_up']);
    const [done] = getOrderActions({ status: 'on_the_way', order_type: 'delivery' }, 'courier');
    expect(done).toMatchObject({ id: 'confirm_delivery', to: 'delivered', via: 'complete' });
    expect(ids({ status: 'ready', order_type: 'delivery' }, 'courier')).toEqual([]);
  });

  it('offers nothing on a finished order or to a role it has no screen for', () => {
    for (const status of FINISHED_STATUSES) expect(ids({ status, order_type: 'delivery' }, 'manager'), status).toEqual([]);
    expect(ids({ status: 'new', order_type: 'delivery' }, 'customer')).toEqual([]);
    expect(ids({ status: 'new', order_type: 'delivery' }, 'cook')).toEqual([]);
  });

  it('moves only to statuses the order statuses table knows', () => {
    for (const status of ORDER_STATUSES) {
      for (const type of ['delivery', 'pickup', 'dine_in'] as const) {
        for (const role of ['manager', 'courier']) {
          for (const action of getOrderActions({ status, order_type: type }, role)) {
            expect(isOrderStatus(action.to)).toBe(true);
          }
        }
      }
    }
  });
});

describe('a POS order ends only at the till', () => {
  const TERMINAL = ['delivered', 'canceled', 'rejected'];

  it('knows a POS channel by its prefix', () => {
    expect(['pos_hall', 'pos_takeaway'].every(isPosChannel)).toBe(true);
    expect(['telegram', 'mobile', 'aggregator', '', undefined, null].some(isPosChannel)).toBe(false);
  });

  it('offers no action that would end a POS order, whatever the role, type or status', () => {
    for (const channel of ['pos_hall', 'pos_takeaway']) {
      for (const status of ORDER_STATUSES) {
        for (const order_type of ['delivery', 'pickup', 'dine_in'] as const) {
          for (const role of ['owner', 'manager', 'courier']) {
            const offered = getOrderActions({ status, order_type, channel }, role);
            expect(offered.filter((action) => TERMINAL.includes(action.to))).toEqual([]);
          }
        }
      }
    }
  });

  it('still moves a POS order through the kitchen', () => {
    const ids = (status: 'new' | 'accepted' | 'preparing' | 'ready') => getOrderActions({ status, order_type: 'dine_in', channel: 'pos_hall' }, 'manager').map((action) => action.id);
    expect(ids('new')).toEqual(['accept']);
    expect(ids('accepted')).toEqual(['start_preparing']);
    expect(ids('preparing')).toEqual(['mark_ready']);
    expect(ids('ready')).toEqual([]);
  });

  it('leaves an online order as it was', () => {
    expect(getOrderActions({ status: 'ready', order_type: 'dine_in', channel: 'telegram' }, 'manager').map((action) => action.id)).toEqual(['hand_over', 'cancel']);
  });
});
