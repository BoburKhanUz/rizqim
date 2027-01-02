'use client';

import { useState } from 'react';
import { Check, Copy } from 'lucide-react';
import { Button, Dialog, Field, fieldClass } from '@rizqim/ui';
import type { InviteLink } from '@/lib/api/types';
import { copyText } from '@/lib/clipboard';
import { when } from '@/lib/format';
import { useT } from '../I18nProvider';

// The one-time invite link: shown here once, with a copy button. Closing the dialog forgets it (the server cannot show it again;
// "Taklifni qayta yuborish" makes a new one). `text`: in other words than a team member's (Agentlar).
// `byHand`: the link has reached nobody; said as a warning, and copying becomes the main button.
export function InviteLinkDialog({ name, link, text, byHand, warning, onClose }: { name: string; link: InviteLink; text?: string; byHand?: string; warning?: string; onClose: () => void }) {
  const t = useT();
  const [copied, setCopied] = useState(false);

  async function copy() {
    if (await copyText(link.url)) {
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2500);
    }
  }

  return (
    <Dialog
      open
      title={t('team_linkTitle')}
      description={text ?? (link.expires_at ? t('team_linkText', { name, time: when(link.expires_at) }) : t('team_linkTextNoTime', { name }))}
      closeLabel={t('close')}
      onClose={onClose}
      footer={
        <Button variant={byHand ? 'secondary' : 'primary'} onClick={onClose} data-autofocus={byHand ? undefined : true}>
          {t('team_linkDone')}
        </Button>
      }
    >
      {[byHand, warning].filter(Boolean).map((said) => (
        <p key={said} role="alert" className="mb-4 rounded-control bg-warning-soft px-3 py-2.5 text-footnote font-bold text-warning-soft-fg">
          {said}
        </p>
      ))}
      {link.url ? (
        <Field label={t('team_linkLabel')}>
          {(control) => (
            <div className="flex items-stretch gap-2">
              <input {...control} readOnly value={link.url} className={`${fieldClass} min-w-0 flex-1 font-mono text-footnote`} onFocus={(event) => event.currentTarget.select()} />
              <Button variant={byHand ? 'primary' : 'secondary'} data-autofocus={byHand ? true : undefined} icon={copied ? Check : Copy} aria-label={t('team_linkCopy')} onClick={() => void copy()}>
                {copied ? t('copied') : t('copy')}
              </Button>
            </div>
          )}
        </Field>
      ) : (
        <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
          {t('team_linkMissing')}
        </p>
      )}
    </Dialog>
  );
}
