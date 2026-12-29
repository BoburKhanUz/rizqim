import 'package:flutter/material.dart' show ThemeMode;

/// Ilova sozlamalari. Qiymatlar `--dart-define` bilan beriladi:
/// `flutter run --dart-define=RIZQIM_API_URL=https://staging.example.uz/api --dart-define=RIZQIM_REVERB_KEY=...`.
///
/// Firebase (push) ham shu yerda: to'rtta `FIREBASE_*` qiymati berilmasa push o'chiq, ilova odatdagidek ishlaydi.
/// Repozitoriyda kalit ham, `google-services.json` ham yo'q (docs/PHASE7_PLAN.md, 4-bo'lim).
abstract final class AppConfig {
  /// Backend manzili, `/api` bilan tugaydi (yo'llar `/v1/...` dan boshlanadi).
  static const String apiBaseUrl = String.fromEnvironment(
    'RIZQIM_API_URL',
    defaultValue: 'http://localhost/api',
  );

  /// Reverb ilova kaliti (`REVERB_APP_KEY`). Bo'sh bo'lsa real-time o'chiq: ekranlar so'rov bilan yangilanadi.
  static const String reverbKey = String.fromEnvironment('RIZQIM_REVERB_KEY');

  /// Reverb manzili, agar backend bilan bir xostda bo'lmasa (`wss://ws.example.uz`).
  static const String reverbUrl = String.fromEnvironment('RIZQIM_REVERB_URL');

  /// WebSocket'ga yuboriladigan `Origin` (bo'sh — backend manzilining origin'i).
  static const String reverbOrigin = String.fromEnvironment(
    'RIZQIM_REVERB_ORIGIN',
  );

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

  /// Dala sinovi (docs/PHASE7_PLAN.md 3.1) so'rov yuboradigan ochiq sog'liq manzili; bo'sh — shu backend'ning
  /// `/v1/health` i.
  static const String fieldTestUrl = String.fromEnvironment(
    'RIZQIM_FIELD_TEST_URL',
  );

  /// [fieldTestUrl] yoki backend'ning ochiq sog'liq manzili.
  static String get fieldTestHealthUrl =>
      fieldTestUrl.isNotEmpty ? fieldTestUrl : '$apiBaseUrl/v1/health';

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

  /// Yig'ilish turi: bo'sh — oddiy; `field-test` — dala sinovi uchun CI yig'gan APK (docs/COURIER_FIELD_TEST.md).
  static const String buildLabel = String.fromEnvironment('RIZQIM_BUILD_LABEL');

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

  /// Dala sinovi faqat `https://` manzilga so'rov yuboradi: Android ochiq HTTP'ni to'sadi, shuning uchun boshqa
  /// manzil bilan har bir so'rov muvaffaqiyatsiz bo'lib, jadval yolg'on qizil chiqardi. Kotlin tomonda xuddi shu
  /// qoida: `TrackRules.testUrlAllowed`.
  static bool fieldTestUrlAllowed(String url) {
    final Uri? uri = Uri.tryParse(url.trim());
    return uri != null && uri.scheme == 'https' && uri.host.isNotEmpty;
  }

  /// `X-Rizqim-App` sarlavhasi (backend `DeviceApp::COURIER`).
  static const String app = 'courier';

  /// Real-time jonli bo'lmaganda ro'yxatlar shu oraliqda qayta so'raladi (docs/PHASE7_PLAN.md 7.4).
  static const Duration pollInterval = Duration(seconds: 15);

  /// Real-time ulangan bo'lsa ham ehtiyot uchun.
  static const Duration livePollInterval = Duration(seconds: 60);
}
