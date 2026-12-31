import { useState } from 'react';
import { ArrowDownUp, ChevronRight, CircleHelp, FileText, Globe } from 'lucide-react';
import { ChoiceRow, ListRow } from '../../components/look';
import { FOCUS } from '../../components/look/classes';
import { LegalLink } from '../../components/LegalLink';
import { cx, Dialog, PageHeader } from '../../components/ui';
import { profileTexts } from '../../i18n/extra/profile';
import { legalLinks } from '../../lib/legalLinks';
import { hapticFeedback } from '../../lib/telegram';
import { selectionChanged } from '../../lib/twa';
import { useLanguageStore, type Language } from '../../store/languageStore';
import { AccountRows, AppVersion } from './AccountRows';
import { PushSetting } from './PushRow';
import { SettingsGroup } from './SettingsGroup';

// Each by its own name: readable whatever language is on
const LANGUAGES: Record<Language, string> = { uz: "O'zbekcha", ru: 'Русский', en: 'English' };

function LanguageRow() {
  const tx = profileTexts.use();
  const { language, setLanguage } = useLanguageStore();
  const [open, setOpen] = useState(false);
  return (
    <>
      <ListRow
        icon={Globe}
        title={tx('language')}
        value={LANGUAGES[language]}
        onClick={() => {
          hapticFeedback('light');
          setOpen(true);
        }}
      />
      <Dialog open={open} onClose={() => setOpen(false)} title={tx('language')}>
        <div role="radiogroup" aria-label={tx('language')} className="flex flex-col divide-y divide-line">
          {(Object.keys(LANGUAGES) as Language[]).map((code) => (
            <ChoiceRow
              key={code}
              type="radio"
              name="language"
              checked={code === language}
              title={<span lang={code}>{LANGUAGES[code]}</span>}
              controlAtEnd
              onChange={() => {
                selectionChanged();
                setLanguage(code);
                setOpen(false);
              }}
            />
          ))}
        </div>
      </Dialog>
    </>
  );
}

export function SettingsPage() {
  const { t } = useLanguageStore();
  const tx = profileTexts.use();
  const tap = () => hapticFeedback('light');
  const links = legalLinks();
  return (
    <div className="px-5 pb-4 animate-fade-in">
      <PageHeader title={tx('settings')} back />
      <SettingsGroup title={tx('groupApp')}>
        <LanguageRow />
        <PushSetting />
      </SettingsGroup>
      <SettingsGroup title={tx('groupInfo')}>
        <ListRow icon={CircleHelp} title={tx('support')} to="/complaints" onClick={tap} />
        <ListRow icon={ArrowDownUp} title={t('rankingLink')} to="/stores/ranking" onClick={tap} />
        {/* The legal documents, always one tap away (the first-launch notice is shown once) */}
        {([
          [links.terms, t('legalTerms')],
          [links.privacy, t('legalPrivacy')],
        ] as const).map(([href, label]) => (
          <LegalLink key={href} href={href} className={cx('block', FOCUS)}>
            <ListRow icon={FileText} title={label} end={<ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />} />
          </LegalLink>
        ))}
      </SettingsGroup>
      <AccountRows />
      <AppVersion />
    </div>
  );
}
