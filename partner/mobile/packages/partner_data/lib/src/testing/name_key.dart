/// What two spellings of one dish or ingredient have in common: the backend's `App\Domain\PhotoImport\NameKey`, on the
/// same table of cases (`backend/tests/Fixtures/name_key_cases.json`).
String nameKey(String name) => name
    .toLowerCase()
    // е is "ye" at the start of a word and after a vowel
    .replaceAll(RegExp(r'(?<!\p{L})е|(?<=[аоуэиыўеёюя])е', unicode: true), 'ye')
    .replaceAllMapped(
      RegExp('[а-яёўғқҳ]'),
      (Match m) => _cyrillic[m[0]] ?? m[0]!,
    )
    // One sign between two digits
    .replaceAllMapped(RegExp(r'(?<=\d)[^\p{L}\p{N}]+(?=\d)', unicode: true), (
      Match m,
    ) {
      final String sign = m[0]!.replaceFirst(RegExp('^[ \\t\\n\\r]+'), '');
      if (sign.isEmpty) return ' ';
      final String first = String.fromCharCode(sign.runes.first);
      return const <String, String>{
            ',': '.', '–': '-', '—': '-', '−': '-', //
          }[first] ??
          first;
    })
    .replaceAll(
      RegExp(
        r'(?<!\d)[^\p{Ll}\p{Lo}\p{N}]+|[^\p{Ll}\p{Lo}\p{N}]+(?!\d)',
        unicode: true,
      ),
      '',
    );

const Map<String, String> _cyrillic = <String, String>{
  'ў': 'o', 'ғ': 'g', 'қ': 'q', 'ҳ': 'h', 'а': 'a', 'б': 'b', 'в': 'v', //
  'г': 'g', 'д': 'd', 'ё': 'yo', 'ж': 'j', 'з': 'z', 'и': 'i', 'й': 'y',
  'к': 'k', 'л': 'l', 'м': 'm', 'н': 'n', 'о': 'o', 'п': 'p', 'р': 'r',
  'с': 's', 'т': 't', 'у': 'u', 'ф': 'f', 'х': 'x', 'ц': 'ts', 'ч': 'ch',
  'ш': 'sh', 'щ': 'sh', 'ъ': '', 'ы': 'i', 'ь': '', 'э': 'e', 'ю': 'yu',
  'я': 'ya', 'е': 'e',
};
