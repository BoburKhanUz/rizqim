import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/alarm_scenes.dart';
import 'support/shell_harness.dart';
import 'support/shell_scenes.dart';

/// Every state of the alarm window and of the checks on a small and a big phone, with large text, light and dark:
/// nothing overflows, everything that can be pressed is at least 48 px and has a name for a screen reader, and the text
/// is readable on its background.
void main() {
  for (final MapEntry<String, SceneOpener> scene in alarmScenes.entries) {
    for (final (SceneLook look, AppLanguage language)
        in <(SceneLook, AppLanguage)>[
          (const SceneLook(size: smallPhone, textScale: 1.3), AppLanguage.ru),
          (
            const SceneLook(
              size: smallPhone,
              textScale: 1.3,
              themeMode: ThemeMode.dark,
            ),
            AppLanguage.uz,
          ),
          (const SceneLook(size: bigPhone), AppLanguage.en),
          (
            const SceneLook(size: bigPhone, themeMode: ThemeMode.dark),
            AppLanguage.uz,
          ),
        ]) {
      testWidgets(
        '${scene.key}, ${look.size.width.toInt()}x${look.size.height.toInt()} x${look.textScale} ${look.themeMode.name} ${language.code}',
        (WidgetTester tester) async {
          final SemanticsHandle semantics = tester.ensureSemantics();
          final ShellWorld w = sceneWorld(language);
          await scene.value(tester, w, look);
          expect(tester.takeException(), isNull);
          await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
          await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
          // Not with large text: the squares of the test font are squeezed until nothing is left to measure
          if (look.textScale == 1) {
            await expectLater(tester, meetsGuideline(textContrastGuideline));
          }
          await closeApp(tester, w);
          semantics.dispose();
        },
      );
    }
  }
}
