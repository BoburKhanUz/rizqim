import { SETTLE_MS, timeOfPress } from './pressTimes';

// The bottom of the screen changes under a finger that stays where it was: the second tap of a double one lands on what has
// just come up there (the tabs in place of "Tayyor", "Buyurtma berish" in place of the closed notice). So one rule for all
// that stands there: a press is taken only for what was already there, at that place and doing that, at every other press
// of the last 700 ms at the same place. What did not change answers as fast as one can tap, a finger that went elsewhere
// meant what it pressed, and the keyboard and a screen reader always work.

/** What the rule holds for: put on the element that holds the controls (BottomDock, ActionBar). */
export const GUARDED = { 'data-press-guard': '' };

interface Control {
  does: string;
  x: number;
  y: number;
}

// A button is drawn a little smaller while it is pressed: its middle stays
const MOVED_PX = 8;
// The taps of a double one are not further apart
const SAME_PLACE_PX = 48;
const CONTROLS = 'a, button';

function controlOf(element: Element): Control {
  const { left, top, width, height } = element.getBoundingClientRect();
  // A link is where it leads; a button is its words. A number is not part of it: "Savatga 45 000" after "+" is the same button
  const words = () => `${element.getAttribute('aria-label') ?? ''} ${element.textContent}`.replace(/[\d\s]+/g, ' ');
  return { does: element.getAttribute('href') ?? words(), x: left + width / 2, y: top + height / 2 };
}

const same = (a: Control, b: Control) => a.does === b.does && Math.abs(a.x - b.x) < MOVED_PX && Math.abs(a.y - b.y) < MOVED_PX;

/** Watches the whole page, before anything else hears the press. Returns what stops it. */
export function guardPresses(): () => void {
  let recent: { at: number; x: number; y: number; there: Control[] }[] = [];
  const onClick = (event: MouseEvent) => {
    // Not a finger or a mouse: the keyboard, a screen reader, the click a label passes on to its field
    if (event.detail === 0) return;
    const at = timeOfPress(event);
    const { clientX: x, clientY: y } = event;
    recent = recent.filter((press) => at - press.at < SETTLE_MS);
    const control = event.target instanceof Element ? event.target.closest(CONTROLS) : null;
    if (control?.closest('[data-press-guard]')) {
      const pressed = controlOf(control);
      if (recent.some((press) => Math.hypot(press.x - x, press.y - y) < SAME_PLACE_PX && !press.there.some((it) => same(it, pressed)))) {
        // Not kept: it would start the time again, and one who taps on and on would never get through
        event.preventDefault();
        event.stopImmediatePropagation();
        return;
      }
    }
    recent.push({ at, x, y, there: [...document.querySelectorAll(`[data-press-guard] :is(${CONTROLS})`)].map(controlOf) });
  };
  // On the window: a press that is not taken is not one for hooks/useSettled.ts either, which listens on the document
  window.addEventListener('click', onClick, { capture: true });
  return () => window.removeEventListener('click', onClick, { capture: true });
}
