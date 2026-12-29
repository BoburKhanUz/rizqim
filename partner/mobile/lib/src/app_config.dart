import 'package:flutter/material.dart' show ThemeMode;

/// Ilova sozlamalari. Qiymatlar `--dart-define` bilan beriladi:
/// `flutter run --dart-define=RIZQIM_API_URL=https://staging.example.uz/api`.
///
/// Firebase (push) ham shu yerda: to'rtta `FIREBASE_*` qiymati berilmasa push o'chiq, ilova ishlaydi. Repozitoriyda
/// kalit ham, `google-services.json` ham yo'q (docs/PHASE8_PLAN.md, 3-bo'lim). Xuddi shu to'rt qiymatni
/// `android/app/build.gradle.kts` Android resurslariga aylantiradi: ilova yopiq paytda kelgan signal Dart'siz
/// ishlaydi.
abstract final class AppConfig {
  /// Backend manzili, `/api` bilan tugaydi (yo'llar `/v1/...` dan boshlanadi). Bo'sh: server yo'q, ilova telefondagi
  /// soxta server bilan ishlaydi (ekranda aytiladi).
  static const String apiBaseUrl = String.fromEnvironment('RIZQIM_API_URL');

  /// Haqiqiy server berilganmi. Android ochiq HTTP'ni to'sadi, shuning uchun faqat `https://` manzil hisobga
  /// olinadi: boshqa manzil bilan har bir so'rov yiqilib, sinov jadvali yolg'on qizil chiqardi.
  static bool get hasServer => serverUrlAllowed(apiBaseUrl);

  /// [hasServer] ning sof shakli (testlar uchun).
  static bool serverUrlAllowed(String url) {
    final Uri? uri = Uri.tryParse(url.trim());
    return uri != null && uri.scheme == 'https' && uri.host.isNotEmpty;
  }

  /// Ommaviy sayt (infra/landing): maxfiylik siyosati shu yerda. Bo'sh berilsa ham asosiy manzil.
  static const String siteUrl = String.fromEnvironment('RIZQIM_SITE_URL');

  /// Maxfiylik siyosati sahifasi; `null`: sozlangan manzil `https://` emas, hech narsa ochilmaydi.
  static Uri? privacyPage({required bool russian}) =>
      privacyPageOf(siteUrl, russian: russian);

  /// [privacyPage] ning sof shakli (testlar uchun). Sayt o'zbekcha va ruscha.
  static Uri? privacyPageOf(String site, {bool russian = false}) {
    final String base = site.trim().isEmpty
        ? 'https://rizqim.uz'
        : site.trim().replaceFirst(RegExp(r'/+$'), '');
    final Uri? uri = Uri.tryParse(
      '$base/maxfiylik${russian ? '?lang=ru' : ''}',
    );
    return uri != null && uri.scheme == 'https' && uri.host.isNotEmpty
        ? uri
        : null;
  }

  /// Firebase: `google-services.json` dagi `mobilesdk_app_id` (`1:1234567890:android:abc...`).
  static const String firebaseAppId = String.fromEnvironment('FIREBASE_APP_ID');

  /// Firebase: `current_key` (Android API kaliti).
  static const String firebaseApiKey = String.fromEnvironment(
    'FIREBASE_API_KEY',
  );

  /// Firebase: `project_number`.
  static const String firebaseSenderId = String.fromEnvironment(
    'FIREBASE_SENDER_ID',
  );

  /// Firebase: `project_id`.
  static const String firebaseProjectId = String.fromEnvironment(
    'FIREBASE_PROJECT_ID',
  );

  /// Mavzu: `light` yoki `dark` (suratga olish uchun); bo'sh — tizimniki.
  static const String theme = String.fromEnvironment('RIZQIM_THEME');

  /// [theme] ni [ThemeMode] ga aylantiradi.
  static ThemeMode get themeMode => switch (theme) {
    'light' => ThemeMode.light,
    'dark' => ThemeMode.dark,
    _ => ThemeMode.system,
  };

  /// pubspec.yaml'dagi versiya bilan bir xil (scripts/check-app-versions.sh tekshiradi); serverga yuboriladi.
  static const String version = '0.2.0';

  /// pubspec.yaml'dagi qurilish raqami (`0.2.0+2` dagi `2`).
  static const int build = 2;

  /// `<version>+<build>`: `X-Rizqim-App-Version` sarlavhasi va kirish so'rovi uchun.
  static const String fullVersion = '$version+$build';

  /// Yig'ilish turi: bo'sh — oddiy; `field-test` — dala sinovi uchun yig'ilgan APK (docs/PHASE8_PLAN.md 4.8).
  static const String buildLabel = String.fromEnvironment('RIZQIM_BUILD_LABEL');

  /// Dala sinovi uchun yig'ilganmi. Faqat shunday yig'ilishda signal yo'li, zaxira xizmat va "Bezovta qilinmasin"
  /// tekshiruvi tugmalari hamda to'liq push tokenni ulashish tugmasi bor; xuddi shu `--dart-define` dan
  /// `android/app/build.gradle.kts` Kotlin tomoni o'qiydigan `alert_field_test` resursini yasaydi.
  static bool get fieldTest => isFieldTest(buildLabel);

  /// [fieldTest] ning sof shakli (testlar uchun).
  static bool isFieldTest(String label) => label == 'field-test';

  /// Telefon signal xotirasi qaysi serverniki ekanini bilishi uchun nom: manzilning host qismi (port bilan);
  /// server yo'q bo'lsa `fake`. Boshqa serverda signal raqamlari boshqa narsani bildiradi.
  static String get serverName => serverNameOf(apiBaseUrl);

  /// [serverName] ning sof shakli (testlar uchun).
  static String serverNameOf(String url) {
    if (!serverUrlAllowed(url)) return 'fake';
    final Uri uri = Uri.parse(url.trim());
    return uri.hasPort ? '${uri.host}:${uri.port}' : uri.host;
  }

  /// Yig'ilgan commit'ning qisqa xeshi (CI beradi); bo'sh — noma'lum.
  static const String commit = String.fromEnvironment('RIZQIM_COMMIT');

  /// Ekranda va ulashilgan natijada ko'rinadigan nom: `0.2.0+2 · field-test · 1a2b3c4`.
  static String get buildName =>
      describeBuild(version: fullVersion, label: buildLabel, commit: commit);

  /// [buildName] ning sof shakli (testlar uchun).
  static String describeBuild({
    required String version,
    required String label,
    required String commit,
  }) => <String>[
    version,
    if (label.isNotEmpty) label,
    if (commit.isNotEmpty) commit,
  ].join(' · ');

  /// `X-Rizqim-App` sarlavhasi: backend `DeviceApp::PARTNER` (H0-S0 qo'shadi; docs/PHASE8_PLAN.md 6.1).
  static const String app = 'partner';
}
