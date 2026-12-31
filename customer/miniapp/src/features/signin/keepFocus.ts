import type { MouseEvent } from 'react';

/**
 * onMouseDown of what is pressed while a code is typed: the field keeps the focus, so the keyboard stays and the screen
 * does not move away from under the finger before the tap is over.
 */
export const keepFocus = (event: MouseEvent): void => event.preventDefault();
