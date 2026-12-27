import { hapticFeedback } from '../../lib/telegram';
import { trackAddToCart } from '../../hooks/useAnalytics';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { useCartStore, type PendingCartItem } from '../../store/cartStore';
import { Button, Dialog } from '../ui';

interface ReplaceCartDialogProps {
  // The item that could not be added because the cart holds another store's food; null: closed
  pending: PendingCartItem | null;
  onClose: () => void;
}

// "The cart has food of another restaurant: empty it and add this one?" The one place that asks it (home, store and
// category pages).
export function ReplaceCartDialog({ pending, onClose }: ReplaceCartDialogProps) {
  const t = checkoutTexts.use();
  const forceClearAndAdd = useCartStore((state) => state.forceClearAndAdd);

  return (
    <Dialog
      open={pending !== null}
      variant="center"
      role="alertdialog"
      hideClose
      onClose={onClose}
      title={t('replaceTitle')}
      description={t('replaceText')}
      footer={
        <>
          <Button
            variant="secondary"
            onClick={() => {
              hapticFeedback('light');
              onClose();
            }}
          >
            {t('replaceNo')}
          </Button>
          <Button
            data-autofocus
            onClick={() => {
              if (pending) {
                forceClearAndAdd(pending.item, pending.storeInfo);
                trackAddToCart(pending.item);
                hapticFeedback('success');
              }
              onClose();
            }}
          >
            {t('replaceYes')}
          </Button>
        </>
      }
    />
  );
}
