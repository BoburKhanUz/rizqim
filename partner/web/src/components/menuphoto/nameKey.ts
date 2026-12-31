const CYRILLIC: Record<string, string> = {
  ...{ ў: 'o', ғ: 'g', қ: 'q', ҳ: 'h', а: 'a', б: 'b', в: 'v', г: 'g', д: 'd', ё: 'yo', ж: 'j', з: 'z', и: 'i', й: 'y', к: 'k', л: 'l', м: 'm', н: 'n' },
  ...{ о: 'o', п: 'p', р: 'r', с: 's', т: 't', у: 'u', ф: 'f', х: 'x', ц: 'ts', ч: 'ch', ш: 'sh', щ: 'sh', ъ: '', ы: 'i', ь: '', э: 'e', ю: 'yu', я: 'ya', е: 'e' },
};
const DASHES: Record<string, string> = { '': ' ', ',': '.', '–': '-', '—': '-', '−': '-' };
// What PHP's trim() takes off: a no-break space is not among them
const PHP_SPACES = ' \t\n\r\v\0';
const isDigit = (sign: string | undefined) => sign !== undefined && /\d/.test(sign);

// What two spellings of one dish have in common, the same as the server's App\Domain\MenuPhoto\Printed\NameKey: letter case, spaces,
// apostrophes, brackets and Cyrillic letters make no other dish; "1/2" is not "12". Empty for a name without letters and digits.
// Both run the table backend/tests/Fixtures/name_key_cases.json. (No lookbehind in here: older iPhones cannot read it.)
export function nameKey(name: string): string {
  return name
    .toLowerCase()
    .replace(/е/g, (letter, at: number, whole: string) => (at === 0 || !/\p{L}/u.test(whole[at - 1] ?? '') || 'аоуэиыўеёюя'.includes(whole[at - 1] ?? '') ? 'ye' : letter))
    .replace(/[а-яёўғқҳ]/g, (letter) => CYRILLIC[letter] ?? letter)
    .replace(/(\d)([^\p{L}\p{N}]+)(?=\d)/gu, (_, digit: string, between: string) => {
      const sign = [...between].find((one) => !PHP_SPACES.includes(one)) ?? '';
      return digit + (DASHES[sign] ?? sign);
    })
    .replace(/[^\p{Ll}\p{Lo}\p{N}]+/gu, (signs, at: number, whole: string) => ([...signs].length === 1 && isDigit(whole[at - 1]) && isDigit(whole[at + signs.length]) ? signs : ''));
}
