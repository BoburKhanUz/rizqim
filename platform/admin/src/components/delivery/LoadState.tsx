import { CardSkeletons, InlineError } from '@rizqim/ui';
import { errorText } from '@/lib/errors';
import { useT } from '../I18nProvider';

// What stands where a list or a card is not there yet: it is loading, or it failed and can be asked again
export function LoadState({ query }: { query: { isError: boolean; error: unknown; isFetching: boolean; refetch: () => unknown } }) {
  const t = useT();
  if (query.isError) return <InlineError title={t('delivery_loadError')} message={errorText(query.error, t)} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />;
  return <CardSkeletons count={2} lines={2} label={t('loading')} />;
}
