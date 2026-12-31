// What the sign-in screens need from the build they run in (src/platform/app/signin/port.ts). The screens know nothing of
// tokens: a step's answer is handed on as it came, and `enter` says whether it signed the person in.
import type { ServerAnswer } from './answers';
import type { AskedChannel, ProvedChannel } from './codeChannel';

/** What GET /app/config says about signing in at all. 'unknown': could not be asked, the server decides at the next step. */
export type Readiness = 'open' | 'off' | 'outdated' | 'unknown';

export interface SignInPort {
  /** Asked with the first number, not before: nothing is sent while the person only looks at the screen. */
  ready(): Promise<Readiness>;
  sendCode(phone: string, channel: AskedChannel): Promise<ServerAnswer>;
  verify(input: { phone: string; code: string; channel?: ProvedChannel }): Promise<ServerAnswer>;
  selectAccount(input: { selection_token: string; ref: string }): Promise<ServerAnswer>;
  approval(input: { approval_token: string }): Promise<ServerAnswer>;
  decline(input: { approval_token: string }): Promise<ServerAnswer>;
  claim(input: { claim_token: string; answer: 'mine' | 'not_mine' }): Promise<ServerAnswer>;
  /** The data of a step that signed in. false: the answer names nobody. */
  enter(data: Record<string, unknown>): Promise<boolean>;
  /** The code of the SMS, where the platform hands it over. Returns the function that stops listening. */
  listenForCode(onCode: (code: string) => void): () => void;
  /** The app is in front again (back from Telegram). Returns the unsubscribe. */
  onReturn(listener: () => void): () => void;
  /** Where support is written to. */
  supportUrl(): string;
  openUrl(url: string): void;
}
