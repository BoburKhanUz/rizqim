import { fireEvent, render, screen } from '@testing-library/react';
import { App } from '../App';
import { queries } from '../data';
import { useDrafts, writeAll } from '../drafts/store';
import { useNet } from '../net';
import { useSession } from '../session';

/** The app opened anew at this address, by an agent the server knows (test/server.ts). */
export function openApp(path: string): void {
  writeAll();
  queries.clear();
  useSession.setState({ phase: 'starting', me: null, consent: null, message: '', final: false, busy: false });
  useDrafts.setState({ agent: null, drafts: {}, photos: {}, news: {} });
  useNet.setState({ online: true });
  window.history.replaceState(null, '', `/agents${path}`);
  render(<App />);
}

export const at = () => window.location.pathname.replace('/agents', '');

// fireEvent's click has no `detail`: the double-tap guard takes it as a keyboard's
export const press = (name: string | RegExp) => fireEvent.click(screen.getByRole('button', { name }));
export const fill = (label: string | RegExp, value: string) => fireEvent.change(screen.getByLabelText(label), { target: { value } });
