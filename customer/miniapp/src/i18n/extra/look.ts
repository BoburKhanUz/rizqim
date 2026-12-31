import { defineTexts } from '../defineTexts';

// The words of the customer's shared pieces (components/look, components/navigation).
export const lookTexts = defineTexts({
  uz: {
    // The names of a tab with a number or a dot, for a screen reader: the visible word is in them
    cartTab: 'Savat, {{count}} ta taom',
    ordersTabOnWay: "Buyurtmalar, bittasi yo'lda",
  },
  ru: {
    cartTab: 'Корзина, блюд: {{count}}',
    ordersTabOnWay: 'Заказы, один уже в пути',
  },
  en: {
    cartTab: 'Cart, items: {{count}}',
    ordersTabOnWay: 'Orders, one is on its way',
  },
});
