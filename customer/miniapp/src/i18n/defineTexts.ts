// Texts a row adds without touching the shared table (store/languageStore.ts): each row keeps its own file in
// src/i18n/extra/ and nobody edits anyone else's.
//
//   // src/i18n/extra/signin.ts
//   export const signinTexts = defineTexts({
//     uz: { title: 'Kirish', resend: '{{seconds}} soniyadan keyin qayta yuborish' },
//     ru: { title: 'Вход', resend: 'Отправить снова через {{seconds}} с' },
//     en: { title: 'Sign in', resend: 'Send again in {{seconds}} s' },
//   });
//
//   const t = signinTexts.use();          // in a component: follows the language the user picked
//   t('resend', { seconds: 42 });
//   signinTexts.get('title');             // outside React
//
// Uzbek is the source: Russian and English must have exactly its keys (checked by the compiler, and for every file in
// extra/ by src/i18n/extra.test.ts).
import { useLanguageStore, type Language } from '../store/languageStore';

export type Replacements = Record<string, string | number>;

export interface Texts<Key extends string> {
  /** The table itself (tests, tooling). */
  readonly table: Readonly<Record<Language, Readonly<Record<Key, string>>>>;
  /** A hook: the translator for the current language. */
  use(): (key: Key, replacements?: Replacements) => string;
  /** The text in the current language (or in `language`), outside React. */
  get(key: Key, replacements?: Replacements, language?: Language): string;
}

function fill(text: string, replacements?: Replacements): string {
  if (!replacements) return text;
  let filled = text;
  for (const [name, value] of Object.entries(replacements)) filled = filled.replaceAll(`{{${name}}}`, String(value));
  return filled;
}

export function defineTexts<const Uz extends Record<string, string>>(table: {
  uz: Uz;
  ru: Record<keyof Uz, string>;
  en: Record<keyof Uz, string>;
}): Texts<keyof Uz & string> {
  type Key = keyof Uz & string;
  const text = (language: Language, key: Key): string => (table[language] ?? table.uz)[key] ?? table.uz[key] ?? key;
  return {
    table: table as Texts<Key>['table'],
    use() {
      const language = useLanguageStore((state) => state.language);
      return (key, replacements) => fill(text(language, key), replacements);
    },
    get: (key, replacements, language = useLanguageStore.getState().language) => fill(text(language, key), replacements),
  };
}
