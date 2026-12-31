import { useKeyboard } from '../../platform/hooks';

/** A field, its button and the other ways on need about this much above the keyboard. */
const ROOM_PX = 440;

/** `typing`: the keyboard is open. `tight`: and on a low phone what is left above it is little, so the screen draws itself smaller. */
export function useTyping(): { typing: boolean; tight: boolean } {
  const { open, height } = useKeyboard();
  return { typing: open, tight: open && window.innerHeight - height < ROOM_PX };
}
