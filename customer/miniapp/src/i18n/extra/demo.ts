import { defineTexts } from '../defineTexts';

// The sample build of the installed app (src/platform/app/native/demo): never part of a release
export const demoTexts = defineTexts({
  uz: {
    label: 'Namuna: buyurtmalar haqiqiy emas',
    outside: "Namunada tashqi sahifalar ochilmaydi.",
    leave: "Namunada kirish ekrani yo'q, shuning uchun hisobdan chiqilmaydi.",
  },
  ru: {
    label: 'Образец: заказы не настоящие',
    outside: 'В образце внешние страницы не открываются.',
    leave: 'В образце нет экрана входа, поэтому выйти из аккаунта нельзя.',
  },
  en: {
    label: 'Sample: orders are not real',
    outside: 'The sample does not open outside pages.',
    leave: 'The sample has no sign-in screen, so you cannot sign out of it.',
  },
});
