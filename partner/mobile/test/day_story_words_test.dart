import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_core/rizqim_core.dart' show RzLocale;
import 'package:rizqim_partner/src/features/today/day_story_l10n.dart';
import 'package:rizqim_partner/src/features/today/day_story_words.dart';
import 'package:rizqim_partner/src/features/today/day_words.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';
import 'package:rizqim_partner/src/registry.dart';

typedef _Json = Map<String, Object?>;

/// "Kechagi kun" says here what the panel says, in the three languages. The panel writes the file
/// (partner/web/src/components/daystory/phoneWords.test.ts): the words are changed there first.
void main() {
  final _Json panel = jsonDecode(
    File('test/fixtures/day_story_words.json').readAsStringSync(),
  ) as _Json;
  List<_Json> rows(String key) => (panel[key]! as List<Object?>).cast<_Json>();

  test('the same table of texts', () {
    expect(<String, Object?>{
      for (final MapEntry<String, L10nText> e in dayStoryL10n.entries)
        e.key.replaceFirst('today.ds.', 'ds_'): <String, String>{
          for (final AppLanguage l in AppLanguage.values)
            l.code: e.value
                .of(l)
                .replaceAllMapped(RegExp(r'\{\w+\}'), (Match m) => '{${m[0]}}'),
        },
    }, panel['texts']);
  });

  for (final AppLanguage language in AppLanguage.values) {
    final AppL10n tr = AppL10n(language, mergedTexts());

    test('days in words: ${language.code}', () {
      final RzLocale locale = RzLocale.parse(language.code);
      for (final _Json row in rows('days')) {
        final String day = row['day']! as String;
        final ({String compared, String when}) base = baseInWords(
          day,
          row['base']! as String,
          locale,
        );
        expect(<String, String>{
          'day': dayInWords(day, locale),
          'compared': base.compared,
          'when': base.when,
        }, (row['words']! as _Json)[language.code]);
      }
    });

    for (final _Json row in rows('stories')) {
      test('${row['name']}: ${language.code}', () {
        final DayStory story = DayStory.tryParse(row['story']! as _Json)!;
        expect(story.hasNewerReasons, isFalse);
        final _Json said = <String, Object?>{
          'card': figureTitle(tr, story, card: true),
          'title': figureTitle(tr, story),
          'sum': storyMoney(tr, story.value!),
          'coverage': coverageText(tr, story),
          'refunded': refundedText(tr, story),
          'difference': differenceText(tr, story),
          'compared': comparedText(tr, story),
          'reasons': <Object?>[
            for (final DayStoryReason r in story.reasons)
              <String, Object?>{
                'title': reasonWords(tr, story, r).title,
                'text': reasonWords(tr, story, r).text,
                'amount': signedAmount(tr, r.amount),
              },
          ],
          'other': signedAmount(tr, story.other),
        };
        expect(said, (row['words']! as _Json)[language.code]);
      });
    }
  }
}
