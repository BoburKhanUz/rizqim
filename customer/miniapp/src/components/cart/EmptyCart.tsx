import { Link } from 'react-router-dom';
import { shopButtonClasses } from '../look';
import { hapticFeedback } from '../../lib/telegram';
import { PICTURES } from '../../pictures';
import { useLanguageStore } from '../../store/languageStore';

// Nothing in the cart yet: the empty bag and the way to the dishes.
export function EmptyCart() {
  const { t } = useLanguageStore();
  return (
    <div className="flex flex-1 flex-col items-center px-4 pt-14 pb-8 text-center">
      <img src={PICTURES.emptyCart} alt="" className="h-[200px] w-auto" />
      <h2 className="mt-7 text-screen font-extrabold text-fg">{t('cartEmptyTitle')}</h2>
      <p className="mt-2 max-w-[18rem] text-item text-fg-muted">{t('cartEmptyText')}</p>
      <Link to="/" onClick={() => hapticFeedback('light')} className={shopButtonClasses({ kind: 'main', className: 'mt-6 px-8!' })}>
        {t('cartToCatalog')}
      </Link>
    </div>
  );
}
