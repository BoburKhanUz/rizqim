import { useEffect, type ReactNode } from 'react';
import { SignIn } from '../../features/signin/SignIn';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import type { PlatformShell } from '../types';
import { useAccount, useAccountWatch } from './gate/account';
import { useAppConfig } from './gate/appConfig';
import { mayStayOpen, usePath } from './gate/outdatedPaths';
import { proofState } from './gate/proof';
import { DeletionScreen, NameScreen, NoticeWindow, Opening, ProofOffer, ProofScreen, UnreachableScreen, UpdateScreen } from './gate/screens';
import { startSession, useSession } from './session/session';
import { signInPort } from './signin/port';

// PlatformShell.Gate in the installed app: the app's own screens (`children`) are there only while somebody is signed in and
// nothing stands before them.
export const Gate: PlatformShell['Gate'] = ({ children }) => {
  const phase = useSession((state) => state.phase);
  const farewell = useSession((state) => state.farewell);
  const outdated = useAppConfig((config) => config.release === 'outdated');
  const language = useLanguageStore((state) => state.language);

  useEffect(() => void startSession(), []);
  // Screen readers follow the language the person picked (App.tsx does the same once the app is open)
  useEffect(() => {
    document.documentElement.lang = language;
  }, [language]);

  switch (phase) {
    case 'starting':
      return <Opening />;
    case 'unreachable':
      return <UnreachableScreen />;
    case 'signedOut':
      return <div data-testid="app-sign-in-gate">{outdated ? <UpdateScreen /> : <SignIn port={signInPort} farewell={farewell} />}</div>;
    case 'signedIn':
      return <SignedIn>{children}</SignedIn>;
  }
};

function SignedIn({ children }: { children: ReactNode }) {
  useAccountWatch();
  const notice = useAccount((state) => state.notice);
  return (
    <>
      <Doors>{children}</Doors>
      {notice && <NoticeWindow key={notice.id} notice={notice} />}
    </>
  );
}

// One at a time, the gravest first
function Doors({ children }: { children: ReactNode }) {
  const user = useAuthStore((state) => state.user);
  const deletion = useSession((state) => state.deletion);
  const isNew = useSession((state) => state.isNew);
  const outdated = useAppConfig((config) => config.release === 'outdated');
  const notice = useAccount((state) => state.notice);
  const mayOffer = useAccount((state) => state.mayOffer);
  const path = usePath();
  const proof = proofState(user);

  if (deletion) return <DeletionScreen deletion={deletion} />;
  if (isNew) return <NameScreen />;
  if (proof === 'forced') return <ProofScreen />;
  if (outdated && !mayStayOpen(path)) {
    return (
      <UpdateScreen
        onOrders={() => {
          // The router is not there yet: it opens at this address
          window.history.replaceState(null, '', '/orders');
        }}
      />
    );
  }
  const offered = proof === 'offer' && !outdated && !notice && mayOffer;
  return (
    <>
      {children}
      {offered && <ProofOffer />}
    </>
  );
}
