import { defineTexts } from '../defineTexts';

// The words of the customer's shared pieces (components/look, components/navigation).
export const lookTexts = defineTexts({
  uz: {
    // After the word of a tab, for a screen reader
    tabCount: ', {{count}} ta taom',
    tabOnWay: ", bittasi yo'lda",
  },
  ru: {
    tabCount: ', блюд: {{count}}',
    tabOnWay: ', один уже в пути',
  },
  en: {
    tabCount: ', items: {{count}}',
    tabOnWay: ', one is on its way',
  },
});
