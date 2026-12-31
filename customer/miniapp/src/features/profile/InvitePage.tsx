import { Gift } from 'lucide-react';
import { NightCard } from '../../components/look';
import { PageHeader } from '../../components/ui';
import { useMainButton } from '../../hooks/useMainButton';
import { profileTexts } from '../../i18n/extra/profile';
import { formatMoney } from '../../lib/format';
import { hapticFeedback } from '../../lib/telegram';
import { platform } from '../../platform';
import { useAuthStore } from '../../store/authStore';
import { useLanguageStore } from '../../store/languageStore';
import { INVITE_BONUS, INVITE_MIN_ORDER } from './invite';

export function InvitePage() {
  const { t, language } = useLanguageStore();
  const tx = profileTexts.use();
  const userId = useAuthStore((state) => state.user?.id);
  const code = `rizqim_${userId}`;
  const min = formatMoney(INVITE_MIN_ORDER, language);

  useMainButton({
    text: tx('inviteShare'),
    visible: Boolean(userId),
    onClick: () => {
      hapticFeedback('success');
      platform.share(`https://t.me/${import.meta.env.VITE_BOT_USERNAME || 'rizqimbot'}?start=${code}`, t('inviteMessage'));
    },
  });

  return (
    <div className="px-5 pb-4 animate-fade-in">
      <PageHeader title={tx('invite')} back />

      <NightCard className="mt-2 flex min-h-[236px] flex-col px-[22px] pt-6">
        <p className="text-[44px]/[50px] font-extrabold break-words">{formatMoney(INVITE_BONUS, language)}</p>
        {/* The gift is beside the words, or under them where there is no room: never over them, never cut */}
        <div className="mt-1.5 flex flex-1 flex-wrap items-end justify-end gap-x-3 gap-y-2">
          <p className="flex-1 basis-[150px] self-start text-[18px]/[25px] font-semibold">{tx('inviteFor')}</p>
          <Gift aria-hidden="true" strokeWidth={1.25} className="size-[clamp(100px,31vw,140px)] shrink-0 text-action" />
        </div>
      </NightCard>

      <ol className="mt-6 flex flex-col gap-4">
        {[tx('inviteStep1'), tx('inviteStep2', { min }), tx('inviteStep3')].map((step, index) => (
          <li key={step} className="flex items-center gap-3.5">
            <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-full bg-soft text-[17px] font-extrabold">
              {index + 1}
            </span>
            <span className="min-w-0 text-item font-semibold break-words">{step}</span>
          </li>
        ))}
      </ol>

      <p className="mt-5 text-note text-fg-muted">{tx('inviteNote', { min })}</p>
      {userId && (
        <p className="mt-3 text-note text-fg-muted">
          {tx('inviteCode')}: <span className="font-bold text-fg select-text">{code}</span>
        </p>
      )}
    </div>
  );
}
