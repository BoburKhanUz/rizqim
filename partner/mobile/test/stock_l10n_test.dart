import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/features/stock/l10n.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

const String _sections = '../web/src/i18n/sections';

/// What the app says for itself: the panel has no such button, or says it on another kind of page.
const Set<String> _own = <String>{
  'stock.tab',
  'stock.title',
  'stock.take',
  'stock.choose',
  'stock.which',
  'stock.papers',
  'stock.papersText',
  'stock.noCamera',
  'stock.photoName',
};

/// `sph_mark_sum_plain` → `stock.markSumPlain`.
String _appKey(String key) {
  final int at = key.indexOf('_');
  final String prefix = switch (key.substring(0, at)) {
    'sph' => 'stock.',
    'ph' => 'stock.photo.',
    _ => 'stock.receipt.',
  };
  return prefix +
      key
          .substring(at + 1)
          .replaceAllMapped(
            RegExp(r'_(\w)'),
            (Match m) => m.group(1)!.toUpperCase(),
          );
}

/// The texts of a section file by key and language. The files are plain: a language opens its block, a text is a line.
Map<String, Map<String, String>> _panel(String file) {
  final RegExp opens = RegExp(r'^(?:  (uz|ru|en): \{|const (uz) = \{)');
  final RegExp text = RegExp(
    r'''^\s+(\w+): (?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)"),\s*$''',
  );
  final Map<String, Map<String, String>> found =
      <String, Map<String, String>>{};
  String language = '';
  for (final String line in File('$_sections/$file').readAsLinesSync()) {
    final RegExpMatch? block = opens.firstMatch(line);
    if (block != null) language = (block.group(1) ?? block.group(2))!;
    final RegExpMatch? m = text.firstMatch(line);
    if (m == null || language.isEmpty) continue;
    (found[m.group(1)!] ??=
        <String, String>{})[language] = (m.group(2) ?? m.group(3))!
        .replaceAll(r'\u2060', '\u2060')
        .replaceAllMapped(RegExp(r'\\(.)'), (Match m) => m.group(1)!)
        .replaceAll('{{', '{')
        .replaceAll('}}', '}');
  }
  return found;
}

/// One paper is looked at on the phone and on the computer: both say the same.
void main() {
  test('the texts are those of the panel, word for word', () {
    final Map<String, Map<String, String>> panel =
        <String, Map<String, String>>{
          for (final String file in const <String>[
            'stockphoto.ts',
            'photo.ts',
            'stockReceipts.ts',
          ])
            for (final MapEntry<String, Map<String, String>> e in _panel(
              file,
            ).entries)
              _appKey(e.key): e.value,
        };
    stockL10n.forEach((String key, L10nText text) {
      if (_own.contains(key)) return;
      for (final AppLanguage language in AppLanguage.values) {
        expect(
          text.of(language),
          panel[key]?[language.code],
          reason: '$key (${language.code})',
        );
      }
    });
    expect(_own.difference(stockL10n.keys.toSet()), isEmpty);
  });
}
