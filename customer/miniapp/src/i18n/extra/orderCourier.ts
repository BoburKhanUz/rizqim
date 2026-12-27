import { defineTexts } from '../defineTexts';

// Phase 7 (K1): the customer's order while the courier is on the way (components/OrderCourier.tsx)
export const orderCourierTexts = defineTexts({
  uz: {
    title: "Kuryeringiz yo'lda",
    code: 'Kuryerga aytadigan kod',
    codeHint: "Kodni kuryerga faqat ovqatni qo'lingizga olganda ayting.",
  },
  ru: {
    title: 'Ваш курьер в пути',
    code: 'Код для курьера',
    codeHint: 'Назовите код курьеру, только когда получите заказ в руки.',
  },
  en: {
    title: 'Your courier is on the way',
    code: 'Code for the courier',
    codeHint: 'Tell the courier the code only when the food is in your hands.',
  },
});
