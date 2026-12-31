import { Fragment, useEffect, useState, type ReactNode } from 'react';
import { X } from 'lucide-react';
import { useAuthStore } from '../store/authStore';
import { useConsentStore } from '../store/consentStore';
import { useLanguageStore } from '../store/languageStore';
import { isCustomerRole } from '../lib/roles';
import { legalLinks } from '../lib/legalLinks';
import { useKeyboard } from '../platform/hooks';
import { IconButton } from './ui';
import { LegalLink } from './LegalLink';

// A translated sentence with {{name}} placeholders, each replaced by a node (here: a link)
function withNodes(template: string, nodes: Record<string, ReactNode>): ReactNode[] {
  return template.split(/(\{\{\w+\}\})/).map((part, index) => {
    const name = /^\{\{(\w+)\}\}$/.exec(part)?.[1];
    return <Fragment key={index}>{name && name in nodes ? nodes[name] : part}</Fragment>;
  });
}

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
  const { open: typing } = useKeyboard();
  const [visible, setVisible] = useState(() => !useConsentStore.getState().noticeSeen);

  useEffect(() => {
    if (visible && !typing) useConsentStore.getState().markNoticeSeen();
  }, [visible, typing]);

  // The little room over a keyboard is the page's; the line comes back after it
  if (!visible || typing) return null;
  const links = legalLinks();
  const linkClass = 'font-medium text-fg underline underline-offset-2';

  return (
    // A strip on the tabs, edge to edge: nothing of the page is seen around it
    <div
      data-testid="consent-notice"
      role="note"
      className="flex items-center gap-1 border-t border-line bg-surface pl-4 pr-1 text-caption text-fg-muted animate-fade-in"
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
