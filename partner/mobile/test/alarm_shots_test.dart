import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/alarm_scenes.dart';
import 'support/shell_harness.dart';
import 'support/shell_scenes.dart';
import 'support/shots.dart';

/// Every scene opens in Uzbek and in Russian on both phones; with `PARTNER_SHOTS=<folder>` a picture is written.
void main() {
  setUpAll(() async {
    if (shotsFolder != null) await loadShotFonts();
  });
  for (final MapEntry<String, SceneOpener> scene in alarmScenes.entries) {
    testWidgets(scene.key, (WidgetTester tester) async {
      for (final AppLanguage language in <AppLanguage>[
        AppLanguage.uz,
        AppLanguage.ru,
      ]) {
        for (final (Size size, ThemeMode mode) in <(Size, ThemeMode)>[
          (smallPhone, ThemeMode.light),
          (smallPhone, ThemeMode.dark),
          (
            bigPhone,
            language == AppLanguage.ru ? ThemeMode.dark : ThemeMode.light,
          ),
        ]) {
          final ShellWorld w = sceneWorld(language);
          await scene.value(tester, w, SceneLook(size: size, themeMode: mode));
          expect(tester.takeException(), isNull);
          if (shotsFolder != null) {
            await shoot(
              tester,
              '${scene.key}_${language.code}_${size.width.toInt()}_${mode.name}',
            );
          }
          await closeApp(tester, w);
        }
      }
    });
  }
}
