import { defineTexts } from '../defineTexts';

// The sample build of the installed app (src/platform/app/native/demo): never part of a release
export const demoTexts = defineTexts({
  uz: {
    label: 'Namuna: buyurtmalar haqiqiy emas',
    outside: "Namunada tashqi sahifalar ochilmaydi.",
  },
  ru: {
    label: 'Образец: заказы не настоящие',
    outside: 'В образце внешние страницы не открываются.',
  },
  en: {
    label: 'Sample: orders are not real',
    outside: 'The sample does not open outside pages.',
  },
});
