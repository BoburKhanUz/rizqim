import { useLanguageStore, type TranslationKey } from '../../store/languageStore';

const KNOWN: readonly string[] = ['pending', 'owner_replied', 'in_review', 'resolved', 'closed'];

/** How a complaint's status reads: its label, or the raw value for one this app does not know yet. */
export function useStatusLabel(): (status: string) => string {
  const { t } = useLanguageStore();
  return (status) => (KNOWN.includes(status) ? t(`complaintStatus_${status}` as TranslationKey) : status);
}
