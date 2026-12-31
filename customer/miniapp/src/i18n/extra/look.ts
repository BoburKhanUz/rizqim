import { defineTexts } from '../defineTexts';

// The words of the customer's shared pieces (components/look, components/navigation).
export const lookTexts = defineTexts({
  uz: {
    offlineTitle: "Internet yo'q",
    offlineText: "Aloqani tekshirib, qayta urinib ko'ring. Savatingiz joyida turibdi.",
    retry: 'Qayta urinish',
    // The names of a tab with a number or a dot, for a screen reader: the visible word is in them
    cartTab: 'Savat, {{count}} ta taom',
    ordersTabOnWay: "Buyurtmalar, bittasi yo'lda",
  },
  ru: {
    offlineTitle: 'Нет интернета',
    offlineText: 'Проверьте связь и попробуйте ещё раз. Ваша корзина на месте.',
    retry: 'Повторить',
    cartTab: 'Корзина, блюд: {{count}}',
    ordersTabOnWay: 'Заказы, один уже в пути',
  },
  en: {
    offlineTitle: 'No internet',
    offlineText: 'Check your connection and try again. Your cart is still here.',
    retry: 'Try again',
    cartTab: 'Cart, items: {{count}}',
    ordersTabOnWay: 'Orders, one is on its way',
  },
});
