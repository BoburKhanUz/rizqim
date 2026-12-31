import { useRef, useState } from 'react';
import { ShopButton } from '../../components/look';
import { deletionTexts } from '../../i18n/extra/accountDeletion';
import { signinTexts } from '../../i18n/extra/signin';
import { siteBaseUrl } from '../../lib/legalLinks';
import { platform } from '../../platform';
import api from '../../services/api';
import { readFailure } from '../signin/answers';
import { Help } from '../signin/parts';
import { failureText } from '../signin/words';
import { answerOf, WAIT_AT_MOST } from './server';
import { DeletionWaits } from './DeletionWaits';
import { mustReopen, setWaiting, useDeletion, type WaitingDeletion } from './state';

export default function WaitingForDeletion() {
  const deletion = useDeletion((state) => state.waiting);
  return deletion && <WaitingScreen deletion={deletion} />;
}

/**
 * In place of the Mini App while its account waits to be deleted: until when, what holds it, and the way back. (The
 * installed app has the same screen before its own doors: src/platform/app/Gate.tsx.)
 */
export function WaitingScreen({ deletion }: { deletion: WaitingDeletion }) {
  const t = signinTexts.use();
  const own = deletionTexts.use();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [reopen, setReopen] = useState(mustReopen);
  const running = useRef(false);

  const cancel = async () => {
    if (running.current) return;
    // The launch grew too old while this screen was open
    if (mustReopen()) return setReopen(true);
    running.current = true;
    setBusy(true);
    setError(null);
    const answer = await answerOf(api.post('/me/deletion/cancel', undefined, WAIT_AT_MOST));
    running.current = false;
    // 409 not_requested: cancelled already
    if (answer.status === 200 || answer.data?.reason === 'not_requested') return setWaiting(null);
    setBusy(false);
    // The server's word on the launch
    if (mustReopen()) return setReopen(true);
    setError(failureText(t, readFailure(answer)));
  };

  return (
    <DeletionWaits
      deletion={deletion}
      note={reopen && own('reopenToCancel')}
      error={error}
      action={
        reopen ? (
          <ShopButton kind="main" fullWidth onClick={() => platform.close()}>
            {own('close')}
          </ShopButton>
        ) : (
          <ShopButton kind="main" fullWidth loading={busy} onClick={() => void cancel()}>
            {t('deletionCancel')}
          </ShopButton>
        )
      }
      footer={<Help hints={['helpAccount']} supportUrl={siteBaseUrl()} openUrl={(url) => platform.openExternal(url)} />}
    />
  );
}
