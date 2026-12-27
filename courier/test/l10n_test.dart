import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_courier/src/feature.dart';
import 'package:rizqim_courier/src/l10n/l10n.dart';
import 'package:rizqim_courier/src/registry.dart';

Set<String> _placeholders(String text) => <String>{
  for (final RegExpMatch m in RegExp(r'\{(\w+)\}').allMatches(text))
    m.group(1)!,
};

void main() {
  test('every text has all three languages, with the same placeholders', () {
    final List<String> problems = <String>[];
    for (final CourierFeature feature in courierFeatures) {
      feature.l10n.forEach((String key, L10nText text) {
        for (final AppLanguage language in AppLanguage.values) {
          if (text.of(language).trim().isEmpty) {
            problems.add('$key: ${language.code} is empty');
          }
          if (_placeholders(text.of(language))
                  .difference(_placeholders(text.uz))
                  .isNotEmpty ||
              _placeholders(text.uz)
                  .difference(_placeholders(text.of(language)))
                  .isNotEmpty) {
            problems.add('$key: ${language.code} names other placeholders');
          }
        }
      });
    }
    expect(problems, isEmpty);
  });

  test('Uzbek texts are in Latin script, Russian texts in Cyrillic', () {
    final RegExp cyrillic = RegExp('[\u0400-\u04FF]');
    for (final CourierFeature feature in courierFeatures) {
      feature.l10n.forEach((String key, L10nText text) {
        expect(cyrillic.hasMatch(text.uz), isFalse, reason: '$key (uz)');
        expect(cyrillic.hasMatch(text.en), isFalse, reason: '$key (en)');
      });
    }
  });

  test('a text is looked up in the chosen language and filled in', () {
    const Map<String, L10nText> texts = <String, L10nText>{
      'x.hello': L10nText(
        uz: 'Salom, {name}',
        ru: 'Привет, {name}',
        en: 'Hi, {name}',
      ),
      'reason.shift_closed': L10nText(
        uz: 'Smena yopiq',
        ru: 'Смена закрыта',
        en: 'Shift is closed',
      ),
    };
    final CourierL10n ru = CourierL10n(AppLanguage.ru, texts);
    expect(ru.t('x.hello', <String, Object?>{'name': 'Ali'}), 'Привет, Ali');
    expect(
      CourierL10n(
        AppLanguage.uz,
        texts,
      ).t('x.hello', <String, Object?>{'name': 'Ali'}),
      'Salom, Ali',
    );
    // A refusal code the app words itself; an unknown one falls back to the server's message
    expect(ru.reason('shift_closed', fallback: 'server'), 'Смена закрыта');
    expect(ru.reason('something_new', fallback: 'server'), 'server');
    expect(ru.reason(null, fallback: 'server'), 'server');
  });

  test(
    'the language follows a code with a region; anything unknown is Uzbek',
    () {
      expect(AppLanguage.of('ru_RU'), AppLanguage.ru);
      expect(AppLanguage.of('en-US'), AppLanguage.en);
      expect(AppLanguage.of('kk'), AppLanguage.uz);
      expect(AppLanguage.of(null), AppLanguage.uz);
    },
  );

  test('the chosen language is saved and comes back', () async {
    final _Store store = _Store();
    final LanguageController first = LanguageController(
      initial: AppLanguage.uz,
      store: store,
    );
    await first.choose(AppLanguage.ru);
    expect(store.value, 'ru');
    final LanguageController second = LanguageController(
      initial: AppLanguage.uz,
      store: store,
    );
    await second.restore();
    expect(second.language, AppLanguage.ru);
  });

  test('a store that fails leaves the language as it is', () async {
    final LanguageController controller = LanguageController(
      initial: AppLanguage.en,
      store: _Store(broken: true),
    );
    await controller.restore();
    expect(controller.language, AppLanguage.en);
    await controller.choose(AppLanguage.ru);
    expect(controller.language, AppLanguage.ru);
  });
}

class _Store implements LanguageStore {
  _Store({this.broken = false});

  final bool broken;
  String? value;

  @override
  Future<String?> read() async {
    if (broken) throw StateError('no storage');
    return value;
  }

  @override
  Future<void> write(String code) async {
    if (broken) throw StateError('no storage');
    value = code;
  }
}
