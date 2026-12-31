// The code that was copied in Telegram, so that nobody has to paste it: looked for when the screen for the bot's code opens
// and each time the app comes to the front on it. A clip is read once, whatever is in it: its time is kept with the record
// of the code (features/signin/pendingCode.ts), its text nowhere.
import { codeInClip } from '../../../features/signin/words';
import { native } from '../native';
import { keepPendingCode, pendingCode } from './pendingCode';

const waitedFor = () => {
  const code = pendingCode();
  return code?.sent.channel === 'telegram' ? code : null;
};

/** The boxes for the bot's code are on the screen. Returns the function that says they are gone. */
export function listenForCopiedCode(onCode: (code: string, fillOnly: boolean) => void): () => void {
  let over = false;
  let looking = false;
  const look = async () => {
    const asked = waitedFor();
    if (looking || !asked) return;
    looking = true;
    const clip = await native().copiedText(Math.max(asked.sentAt, asked.clipAt ?? 0));
    looking = false;
    // The phone answers when the window has the focus: meanwhile the code may be used, over, or another one
    const code = waitedFor();
    if (over || !clip || code?.sentAt !== asked.sentAt) return;
    keepPendingCode({ ...code, clipAt: clip.at });
    const found = codeInClip(clip.text);
    if (found) onCode(found, code.clipRefused === true);
  };
  void look();
  const stop = native().onActive(() => void look());
  return () => {
    over = true;
    stop();
  };
}
