import 'package:flutter/widgets.dart';

// The text registry of the courier app, as it stands there (courier/lib/src/l10n/l10n.dart). Step U moves both into
// packages/dart/rizqim_mobile (docs/PHASE8_PLAN.md section 7); until then this file changes only together with it.

/// The app's three languages (docs/PHASE8_PLAN.md section 3: uz/ru/en, the courier app's Dart tables). Uzbek (Latin) is the
/// default and the fallback.
enum AppLanguage {
  uz('uz', "O'zbekcha"),
  ru('ru', 'Русский'),
  en('en', 'English');

  const AppLanguage(this.code, this.label);

  final String code;

  /// The language's own name, for the language picker.
  final String label;

  Locale get locale => Locale(code);

  /// [code] (`ru`, `ru_RU`, `ru-RU`) as a language; anything else is Uzbek.
  static AppLanguage of(String? code) {
    final String short = (code ?? '').toLowerCase().split(RegExp('[-_]')).first;
    for (final AppLanguage language in values) {
      if (language.code == short) return language;
    }
    return uz;
  }
}

/// One text in the three languages. Placeholders are `{name}`; every language of a text must name the same ones
/// (test/l10n_test.dart).
@immutable
class L10nText {
  const L10nText({required this.uz, required this.ru, required this.en});

  final String uz;
  final String ru;
  final String en;

  String of(AppLanguage language) => switch (language) {
    AppLanguage.uz => uz,
    AppLanguage.ru => ru,
    AppLanguage.en => en,
  };
}

/// A feature's texts: `features/<x>/l10n.dart` holds one, and every key starts with the feature's name and a dot
/// (`shift.start`), so two features can never collide.
typedef L10nTable = Map<String, L10nText>;

/// Looks texts up in the merged tables of every registered feature (lib/src/registry.dart).
class AppL10n {
  AppL10n(this.language, this._texts);

  final AppLanguage language;
  final Map<String, L10nText> _texts;

  /// The text of [key] with `{name}` placeholders filled from [args]. A key that is not in any table comes back as
  /// itself (and fails an assert in debug builds): a missing text must be seen, never crash a screen.
  String t(
    String key, [
    Map<String, Object?> args = const <String, Object?>{},
  ]) {
    final L10nText? text = _texts[key];
    assert(text != null, 'no text for "$key"');
    if (text == null) return key;
    var out = text.of(language);
    if (out.isEmpty) out = text.uz;
    if (args.isEmpty) return out;
    args.forEach((String name, Object? value) {
      out = out.replaceAll('{$name}', '$value');
    });
    return out;
  }

  bool has(String key) => _texts.containsKey(key);

  /// A server refusal by its `data.reason` code (docs/PHASE8_PLAN.md 6.2: "xato data.reason
  /// bilan"): the text of `reason.<code>` when the app has one, otherwise [fallback] (the server's own message,
  /// which is in Uzbek).
  String reason(String? code, {required String fallback}) {
    if (code == null || code.isEmpty) return fallback;
    final String key = 'reason.$code';
    return has(key) ? t(key) : fallback;
  }

  static AppL10n of(BuildContext context) {
    final L10nScope? scope = context
        .dependOnInheritedWidgetOfExactType<L10nScope>();
    assert(scope != null, 'no L10nScope above this widget');
    return scope!.l10n;
  }
}

/// Puts the texts of the chosen language above the app's screens.
class L10nScope extends InheritedWidget {
  const L10nScope({super.key, required this.l10n, required super.child});

  final AppL10n l10n;

  @override
  bool updateShouldNotify(L10nScope oldWidget) =>
      oldWidget.l10n.language != l10n.language;
}

extension L10nContext on BuildContext {
  /// `context.tr.t('shift.start')`.
  AppL10n get tr => AppL10n.of(this);
}

/// Where the chosen language is kept between launches.
abstract class LanguageStore {
  Future<String?> read();
  Future<void> write(String code);
}

/// The language the user chose; until they choose, the phone's language (Uzbek when it is neither Russian nor
/// English).
class LanguageController extends ChangeNotifier {
  LanguageController({AppLanguage? initial, this.store})
    : _language = initial ?? _deviceLanguage();

  final LanguageStore? store;
  AppLanguage _language;

  AppLanguage get language => _language;

  /// Reads the saved choice (call once at start; a failing store leaves the phone's language).
  Future<void> restore() async {
    try {
      final String? saved = await store?.read();
      if (saved != null && saved.isNotEmpty) _language = AppLanguage.of(saved);
    } on Object {
      // the choice is a convenience: never an error at start
    }
    notifyListeners();
  }

  Future<void> choose(AppLanguage language) async {
    if (language == _language) return;
    _language = language;
    notifyListeners();
    try {
      await store?.write(language.code);
    } on Object {
      // kept for this launch only
    }
  }

  static AppLanguage _deviceLanguage() {
    try {
      return AppLanguage.of(
        WidgetsBinding.instance.platformDispatcher.locale.languageCode,
      );
    } on Object {
      return AppLanguage.uz;
    }
  }
}
