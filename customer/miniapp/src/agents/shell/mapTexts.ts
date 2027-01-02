// Stands in for i18n/extra/orders.ts in the agents' build (vite.config.ts): what the map (components/map) says
const TEXTS: Record<string, string> = {
  mapLoading: 'Xarita yuklanmoqda',
  mapFailed: 'Xarita ochilmadi',
  mapFailedHint: "Internetni tekshiring. Manzilni qo'lda ham yozsa bo'ladi.",
  mapReload: 'Qayta yuklash',
  zoomIn: 'Yaqinlashtirish',
  zoomOut: 'Uzoqlashtirish',
};

const text = (key: string): string => TEXTS[key] ?? '';

export const useAddressTexts = () => text;
