import { useEffect, useState } from 'react';
import { X } from 'lucide-react';
import { useAuthStore } from '../store/authStore';
import { useConsentStore } from '../store/consentStore';
import { useLanguageStore } from '../store/languageStore';
import { isCustomerRole } from '../lib/roles';
import { legalLinks } from '../lib/legalLinks';
import { withNodes } from '../lib/withNodes';
import { IconButton } from './ui';
import { LegalLink } from './LegalLink';

// "Click = consent" (owner decision, docs/legal/README.md): a small line at the bottom of the first screen a new customer
// sees, once per Telegram user (store/consentStore.ts). Not for staff roles. It waits while the phone prompt covers the
// screen (a customer with no phone yet), so it is never "shown" under the modal. Marked as seen as soon as it is shown;
// it stays until the customer closes it or leaves the app, and the next launch has no line.
export function ConsentNotice() {
  const user = useAuthStore((state) => state.user);
  const eligible = Boolean(user && isCustomerRole(user.role) && user.phone);
  return eligible ? <ConsentBar /> : null;
}

function ConsentBar() {
  const { t } = useLanguageStore();
  const [visible, setVisible] = useState(() => !useConsentStore.getState().noticeSeen);

  useEffect(() => {
    if (visible) useConsentStore.getState().markNoticeSeen();
  }, [visible]);

  if (!visible) return null;
  const links = legalLinks();
  const linkClass = 'font-medium text-fg underline underline-offset-2';

  return (
    // A strip on the tabs, edge to edge: nothing of the page is seen around it
    <div
      data-testid="consent-notice"
      role="note"
      className="flex items-center gap-1 border-t border-line bg-page pl-5 pr-2 text-caption text-fg-muted animate-fade-in"
    >
      <p className="min-w-0 flex-1 py-1">
        {withNodes(t('consentNoticeApp'), {
          terms: <LegalLink href={links.terms} className={linkClass}>{t('consentTermsLink')}</LegalLink>,
          privacy: <LegalLink href={links.privacy} className={linkClass}>{t('consentPrivacyLink')}</LegalLink>,
        })}
      </p>
      <IconButton icon={X} label={t('close')} onClick={() => setVisible(false)} />
    </div>
  );
}
