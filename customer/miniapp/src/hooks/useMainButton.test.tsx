import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// A fake Telegram WebApp (what lib/telegram exports as `tg`), with a MainButton that remembers its state the way the
// client draws it
type Handler = () => void;
const clickHandlers = new Set<Handler>();
const themeHandlers = new Map<string, Handler>();
const mainButton = {
  text: '',
  isVisible: false,
  isActive: true,
  isProgressVisible: false,
  color: '',
  setParams: vi.fn((params: { text?: string; is_visible?: boolean; is_active?: boolean; color?: string }) => {
    if (params.text !== undefined) mainButton.text = params.text;
    if (params.is_visible !== undefined) mainButton.isVisible = params.is_visible;
    if (params.is_active !== undefined) mainButton.isActive = params.is_active;
    if (params.color !== undefined) mainButton.color = params.color;
  }),
  showProgress: vi.fn(() => {
    mainButton.isProgressVisible = true;
  }),
  hideProgress: vi.fn(() => {
    mainButton.isProgressVisible = false;
  }),
  hide: vi.fn(() => {
    mainButton.isVisible = false;
  }),
  onClick: vi.fn((handler: Handler) => clickHandlers.add(handler)),
  offClick: vi.fn((handler: Handler) => clickHandlers.delete(handler)),
};
const fake = {
  initData: '',
  version: '8.0',
  colorScheme: 'light' as 'light' | 'dark',
  themeParams: {} as Record<string, string>,
  isVersionAtLeast(version: string) {
    const [a, b] = this.version.split('.').map(Number);
    const [c, d] = version.split('.').map(Number);
    return a > c || (a === c && b >= d);
  },
  onEvent: vi.fn((name: string, handler: Handler) => themeHandlers.set(name, handler)),
  offEvent: vi.fn(),
  setHeaderColor: vi.fn(),
  setBackgroundColor: vi.fn(),
  MainButton: mainButton as typeof mainButton | undefined,
};
vi.mock('../lib/telegram', () => ({ tg: fake, hapticFeedback: () => {} }));

const { useMainButton, resetMainButtonForTests } = await import('./useMainButton');
const { MainButtonHost } = await import('../components/ui/MainButtonHost');
const { startTelegramChrome } = await import('../lib/twa');

interface OwnerProps {
  text: string;
  onClick?: () => void | Promise<unknown>;
  enabled?: boolean;
  waiting?: boolean;
  progress?: boolean;
  visible?: boolean;
  settle?: boolean;
  target?: string;
  hostButton?: boolean;
}

// The staff's screens ask for Telegram's own button; these tests are about it wherever Telegram is there
function Owner({ text, onClick = () => {}, enabled, waiting, progress, visible, settle, target, hostButton = true }: OwnerProps) {
  useMainButton({ text, onClick, enabled, waiting, progress, visible, settle, target, hostButton });
  return null;
}

// A page with a main button, and a sheet over it that takes the button over while it is open
function Page({ sheetOpen, onPage = () => {}, onSheet = () => {}, sheetVisible = true }: { sheetOpen: boolean; onPage?: () => void; onSheet?: () => void; sheetVisible?: boolean }) {
  return (
    <>
      <Owner text="Buyurtma berish" onClick={onPage} />
      {sheetOpen && <Owner text="Tasdiqlash" onClick={onSheet} visible={sheetVisible} />}
      <MainButtonHost />
    </>
  );
}

const pressNative = () => act(() => clickHandlers.forEach((handler) => handler()));
const dockButton = () => screen.queryByRole('button');

function openInTelegram(version: string) {
  fake.initData = 'query_id=AAH&hash=abc';
  fake.version = version;
  fake.themeParams = { bg_color: '#ffffff' };
  Object.defineProperty(window, 'TelegramWebviewProxy', { configurable: true, value: { postEvent: () => {} } });
}

let now = 1_000_000;
beforeEach(() => {
  vi.clearAllMocks();
  clickHandlers.clear();
  themeHandlers.clear();
  Object.assign(mainButton, { text: '', isVisible: false, isActive: true, isProgressVisible: false, color: '' });
  fake.MainButton = mainButton;
  fake.initData = '';
  // Presses further apart than the repeat guard, unless a test says otherwise
  now += 10_000;
  vi.spyOn(performance, 'now').mockImplementation(() => now);
});

afterEach(() => {
  resetMainButtonForTests();
  Reflect.deleteProperty(window, 'TelegramWebviewProxy');
  delete document.documentElement.dataset.theme;
});

describe('useMainButton outside Telegram (the button in the bottom dock)', () => {
  it('lets a sheet take the button over and gives it back to the page when the sheet closes', () => {
    const onPage = vi.fn();
    const onSheet = vi.fn();
    const { rerender } = render(<Page sheetOpen={false} onPage={onPage} onSheet={onSheet} />);
    expect(dockButton()).toHaveTextContent('Buyurtma berish');

    rerender(<Page sheetOpen onPage={onPage} onSheet={onSheet} />);
    expect(dockButton()).toHaveTextContent('Tasdiqlash');
    fireEvent.click(dockButton()!);
    expect(onSheet).toHaveBeenCalledTimes(1);
    expect(onPage).not.toHaveBeenCalled();

    now += 10_000;
    rerender(<Page sheetOpen={false} onPage={onPage} onSheet={onSheet} />);
    expect(dockButton()).toHaveTextContent('Buyurtma berish');
    fireEvent.click(dockButton()!);
    expect(onPage).toHaveBeenCalledTimes(1);
  });

  it('shows the owner below while the one on top hides its button', () => {
    render(<Page sheetOpen sheetVisible={false} />);
    expect(dockButton()).toHaveTextContent('Buyurtma berish');
  });

  it('draws nothing when no owner is left', () => {
    const { rerender } = render(<Page sheetOpen />);
    rerender(<MainButtonHost />);
    expect(dockButton()).not.toBeInTheDocument();
  });

  it('does not press a disabled or busy button', () => {
    const onClick = vi.fn();
    const { rerender } = render(
      <>
        <Owner text="Saqlash" onClick={onClick} enabled={false} />
        <MainButtonHost />
      </>,
    );
    expect(dockButton()).toBeDisabled();
    rerender(
      <>
        <Owner text="Saqlash" onClick={onClick} progress />
        <MainButtonHost />
      </>,
    );
    expect(dockButton()).toBeDisabled();
    expect(onClick).not.toHaveBeenCalled();
  });

  it('drops a second press while the first one is still running, and a quick double tap', async () => {
    let finish: () => void = () => {};
    const onClick = vi.fn(() => new Promise<void>((resolve) => (finish = resolve)));
    render(
      <>
        <Owner text="Buyurtma berish" onClick={onClick} />
        <MainButtonHost />
      </>,
    );
    fireEvent.click(dockButton()!);
    now += 10_000;
    fireEvent.click(dockButton()!); // the request of the first press is still running
    expect(onClick).toHaveBeenCalledTimes(1);

    await act(async () => finish());
    now += 10_000;
    fireEvent.click(dockButton()!);
    expect(onClick).toHaveBeenCalledTimes(2);

    // Once a press's request has settled (e.g. the order was refused), pressing again right away is a retry, not a
    // double tap
    await act(async () => finish());
    now += 100;
    fireEvent.click(dockButton()!);
    expect(onClick).toHaveBeenCalledTimes(3);
    await act(async () => finish());

    // A synchronous action pressed twice within a moment (before the screen could disable it) runs once
    const onSync = vi.fn();
    render(
      <>
        <Owner text="Saqlash" onClick={onSync} />
      </>,
    );
    now += 10_000;
    fireEvent.click(screen.getByRole('button', { name: 'Saqlash' }));
    now += 100;
    fireEvent.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(onSync).toHaveBeenCalledTimes(1);
  });
});

describe('useMainButton: the next action of the same button', () => {
  it('is pressed at once, even right after the previous one, where it can be undone', () => {
    const next = vi.fn();
    const save = vi.fn();
    const { rerender } = render(
      <>
        <Owner text="Davom etish" onClick={next} />
        <MainButtonHost />
      </>,
    );
    fireEvent.click(dockButton()!);
    rerender(
      <>
        <Owner text="Saqlash" onClick={save} />
        <MainButtonHost />
      </>,
    );
    now += 50;
    fireEvent.click(dockButton()!);
    expect(next).toHaveBeenCalledTimes(1);
    expect(save).toHaveBeenCalledTimes(1);
  });
});

describe.each(['6.0', '8.0'])("useMainButton inside Telegram %s (Telegram's MainButton)", (version) => {
  beforeEach(() => openInTelegram(version));

  it('shows the page action, hands it to the sheet and back, with one click handler throughout', () => {
    const onPage = vi.fn();
    const onSheet = vi.fn();
    const { rerender, unmount } = render(<Page sheetOpen={false} onPage={onPage} onSheet={onSheet} />);
    expect(mainButton).toMatchObject({ text: 'Buyurtma berish', isVisible: true, isActive: true });
    // The in-page stand-in is not drawn while Telegram's button is used
    expect(dockButton()).not.toBeInTheDocument();

    rerender(<Page sheetOpen onPage={onPage} onSheet={onSheet} />);
    expect(mainButton.text).toBe('Tasdiqlash');
    pressNative();
    expect(onSheet).toHaveBeenCalledTimes(1);
    expect(onPage).not.toHaveBeenCalled();

    now += 10_000;
    rerender(<Page sheetOpen={false} onPage={onPage} onSheet={onSheet} />);
    expect(mainButton).toMatchObject({ text: 'Buyurtma berish', isVisible: true });
    pressNative();
    expect(onPage).toHaveBeenCalledTimes(1);
    expect(mainButton.onClick).toHaveBeenCalledTimes(1);

    unmount();
    expect(mainButton.isVisible).toBe(false);
    expect(clickHandlers.size).toBe(0);
  });

  it('shows the spinner and blocks presses while a request runs', () => {
    const onClick = vi.fn();
    render(<Owner text="Saqlash" onClick={onClick} progress />);
    expect(mainButton.isProgressVisible).toBe(true);
    expect(mainButton.isActive).toBe(false);
    pressNative();
    expect(onClick).not.toHaveBeenCalled();
  });

  it('looks off with a reason on it, and not while it only waits for an answer', () => {
    const style = window.getComputedStyle.bind(window);
    vi.spyOn(window, 'getComputedStyle').mockImplementation((element) =>
      (element as HTMLElement).style.cssText.includes('--rz-brand') ? ({ color: 'rgb(194, 65, 12)' } as CSSStyleDeclaration)
        : (element as HTMLElement).style.cssText.includes('--rz-surface') ? ({ color: 'rgb(255, 255, 255)' } as CSSStyleDeclaration)
          : style(element));
    const onClick = vi.fn();
    const { rerender } = render(<Owner text="Buyurtma berish" onClick={onClick} enabled={false} waiting />);
    expect(mainButton).toMatchObject({ color: '#c2410c', isActive: false });
    pressNative();
    expect(onClick).not.toHaveBeenCalled();
    rerender(<Owner text="Manzilni tanlang" onClick={onClick} enabled={false} />);
    expect(mainButton).toMatchObject({ color: '#ffffff', isActive: false });
    vi.mocked(window.getComputedStyle).mockRestore();
  });

  it('paints the button again when Telegram switches the theme', () => {
    const stop = startTelegramChrome();
    render(<Owner text="Saqlash" />);
    const calls = mainButton.setParams.mock.calls.length;
    fake.colorScheme = 'dark';
    act(() => themeHandlers.get('themeChanged')?.());
    expect(document.documentElement.dataset.theme).toBe('dark');
    expect(mainButton.setParams.mock.calls.length).toBeGreaterThan(calls);
    stop();
  });
});

// The customer's main button stands above the tabs, in the page's own orange: never Telegram's, which is under everything
describe('useMainButton of a shop page inside Telegram', () => {
  beforeEach(() => openInTelegram('8.0'));

  it("is the page's own, and Telegram's stays hidden", () => {
    const onClick = vi.fn();
    render(
      <>
        <Owner text="Buyurtma berish" onClick={onClick} hostButton={false} />
        <MainButtonHost />
      </>,
    );
    expect(mainButton.isVisible).toBe(false);
    expect(mainButton.setParams).not.toHaveBeenCalled();
    fireEvent.click(dockButton()!);
    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it("takes over from a staff screen's and gives it back", () => {
    const screens = (shop: boolean) => (
      <>
        <Owner text="Olib ketdim" />
        {shop && <Owner text="Buyurtma berish" hostButton={false} />}
        <MainButtonHost />
      </>
    );
    const { rerender } = render(screens(false));
    expect(mainButton).toMatchObject({ text: 'Olib ketdim', isVisible: true });
    expect(dockButton()).not.toBeInTheDocument();
    rerender(screens(true));
    expect(mainButton.isVisible).toBe(false);
    expect(clickHandlers.size).toBe(0);
    expect(dockButton()).toHaveTextContent('Buyurtma berish');
    rerender(screens(false));
    expect(mainButton).toMatchObject({ text: 'Olib ketdim', isVisible: true });
    expect(clickHandlers.size).toBe(1);
    expect(dockButton()).not.toBeInTheDocument();
  });

  it('is not left behind by a role that changed: the screen of the other role hides it', () => {
    const { rerender } = render(<Owner key="staff" text="Yetkazildi" />);
    expect(mainButton.isVisible).toBe(true);
    rerender(<Owner key="customer" text="Yangi manzil qo'shish" hostButton={false} />);
    expect(mainButton.isVisible).toBe(false);
  });
});

// A button that spends money (`settle`): it takes the place of another action, under a finger that is still tapping
describe.each(['the dock', 'Telegram'])('useMainButton: an action that cannot be undone, in %s', (where) => {
  beforeEach(() => {
    if (where === 'Telegram') openInTelegram('8.0');
  });
  const press = () => (where === 'Telegram' ? pressNative() : void fireEvent.click(dockButton()!));

  it('is not done by the second tap on what stood there before, of the same screen or another', () => {
    const order = vi.fn();
    const done = vi.fn();
    const one = (inPayment: boolean) => (
      <>
        <Owner text={inPayment ? 'Tayyor' : 'Buyurtma berish'} onClick={inPayment ? done : order} settle={!inPayment} />
        <MainButtonHost />
      </>
    );
    const { rerender, unmount } = render(one(true));
    press();
    rerender(one(false));
    for (const gap of [60, 150, 300]) {
      now += gap;
      press();
    }
    expect(done).toHaveBeenCalledTimes(1);
    expect(order).not.toHaveBeenCalled();
    now += 700;
    press();
    expect(order).toHaveBeenCalledTimes(1);
    unmount();

    const two = (open: boolean) => (
      <>
        <Owner text="Buyurtma berish" onClick={order} settle />
        {open && <Owner text="Manzilni saqlash" onClick={done} />}
        <MainButtonHost />
      </>
    );
    now += 10_000;
    const sheet = render(two(true));
    press();
    sheet.rerender(two(false));
    now += 300;
    press();
    expect(order).toHaveBeenCalledTimes(1);
  });

  it('waits a moment when the action changed by itself, both ways, also with a pause between the two', () => {
    const order = vi.fn();
    const remove = vi.fn();
    const cart = (soldOut: boolean, enabled = true, waiting = false) => (
      <>
        <Owner text={soldOut ? 'Tugaganini olib tashlash' : 'Buyurtma berish'} onClick={soldOut ? remove : order} enabled={enabled} waiting={waiting} settle />
        <MainButtonHost />
      </>
    );
    const { rerender } = render(cart(false));
    rerender(cart(true));
    now += 200;
    press();
    expect(remove).not.toHaveBeenCalled();
    now += 700;
    press();
    expect(remove).toHaveBeenCalledTimes(1);

    now += 10_000;
    rerender(cart(false, false));
    now += 200;
    rerender(cart(false));
    now += 300;
    press();
    expect(order).not.toHaveBeenCalled();
    now += 700;
    press();
    expect(order).toHaveBeenCalledTimes(1);

    // While the total is asked for again the button keeps its look: it is still "Buyurtma berish" that is being pressed
    now += 10_000;
    rerender(cart(false, false, true));
    now += 2000;
    rerender(cart(true));
    now += 200;
    press();
    expect(remove).toHaveBeenCalledTimes(1);
  });

  // One button for "Tayyor" and the order after it
  const step = (text: string, onClick: () => void, progress = false) => (
    <>
      <Owner text={text} onClick={onClick} progress={progress} settle={text !== 'Tayyor'} />
      <MainButtonHost />
    </>
  );

  it('waits a moment after a spinner too: the finger was on its way to the action that ran', () => {
    const done = vi.fn();
    const order = vi.fn();
    const { rerender } = render(step('Tayyor', done));
    press();
    rerender(step('Tayyor', done, true));
    now += 1500;
    rerender(step('Buyurtma berish', order));
    for (const gap of [10, 50, 140]) {
      now += gap;
      press();
    }
    expect(order).not.toHaveBeenCalled();
    now += 500;
    press();
    expect(order).toHaveBeenCalledTimes(1);
  });

  it('is tried again at once after a refusal', () => {
    const order = vi.fn();
    const { rerender } = render(step('Buyurtma berish', order));
    press();
    rerender(step('Buyurtma berish', order, true));
    now += 1000;
    rerender(step('Buyurtma berish', order));
    now += 10;
    press();
    expect(order).toHaveBeenCalledTimes(2);
  });

  it('is done for one who taps slowly on and on: an ignored tap does not start the wait again', () => {
    const order = vi.fn();
    const { rerender } = render(step('Tayyor', vi.fn()));
    press();
    rerender(step('Buyurtma berish', order));
    now += 400;
    press();
    expect(order).not.toHaveBeenCalled();
    now += 400;
    press();
    expect(order).toHaveBeenCalledTimes(1);
  });

  it.each([60, 100, 150])('is not done by a burst of taps %i ms apart', (gap) => {
    const order = vi.fn();
    const { rerender } = render(step('Tayyor', vi.fn()));
    press();
    rerender(step('Buyurtma berish', order));
    for (let passed = gap; passed <= 600; passed += gap) {
      now += gap;
      press();
    }
    expect(order).not.toHaveBeenCalled();
  });

  it('waits a moment when the same words are about another order', () => {
    const deliver = vi.fn();
    const courier = (target: string, progress = false) => (
      <>
        <Owner text="Yetkazib berdim" target={target} onClick={() => deliver(target)} progress={progress} settle />
        <MainButtonHost />
      </>
    );
    const { rerender } = render(courier('K1'));
    press();
    rerender(courier('K1', true));
    now += 1000;
    rerender(courier('K2'));
    now += 100;
    press();
    expect(deliver.mock.calls).toEqual([['K1']]);
    now += 600;
    press();
    expect(deliver.mock.calls).toEqual([['K1'], ['K2']]);
  });

  it("is not dead for as long as the phone's clock was put back", () => {
    const order = vi.fn();
    const clock = vi.spyOn(Date, 'now').mockReturnValue(5_000_000);
    const { rerender } = render(step('Tayyor', vi.fn()));
    press();
    rerender(step('Buyurtma berish', order));
    clock.mockReturnValue(5_000_000 - 3_600_000);
    now += 700;
    press();
    clock.mockReturnValue(5_000_000 - 7_200_000);
    now += 700;
    press();
    expect(order).toHaveBeenCalledTimes(2);
  });

  it('is pressed at once when nothing else could be pressed there', () => {
    const order = vi.fn();
    const cart = (missing: boolean) => (
      <>
        <Owner text={missing ? 'Yetkazish manzilini tanlang' : 'Buyurtma berish'} onClick={order} enabled={!missing} settle />
        <MainButtonHost />
      </>
    );
    const { rerender } = render(cart(true));
    rerender(cart(false));
    now += 10;
    press();
    expect(order).toHaveBeenCalledTimes(1);
  });
});

describe('useMainButton in a Telegram client without a MainButton', () => {
  it('falls back to the button in the dock', () => {
    openInTelegram('8.0');
    fake.MainButton = undefined;
    const onClick = vi.fn();
    render(
      <>
        <Owner text="Buyurtma berish" onClick={onClick} />
        <MainButtonHost />
      </>,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Buyurtma berish' }));
    expect(onClick).toHaveBeenCalledTimes(1);
  });
});
