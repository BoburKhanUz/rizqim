import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'support/branch_scenes.dart';
import 'support/shell_harness.dart';
import 'support/shell_scenes.dart';
import 'support/shots.dart';

/// Every screen of the pause, the working hours and the stop-list on a small and a big phone, also with twice as large
/// a text: nothing overflows, everything that can be pressed is large enough and has a name for a screen reader, and
/// the text is readable. With `PARTNER_SHOTS=<folder>` a picture of each is written.
void main() {
  setUpAll(() async {
    if (shotsFolder != null) await loadShotFonts();
  });
  for (final MapEntry<String, SceneOpener> scene in branchScenes.entries) {
    for (final (SceneLook look, AppLanguage language)
        in const <(SceneLook, AppLanguage)>[
          (SceneLook(size: smallPhone), AppLanguage.uz),
          (SceneLook(size: smallPhone, textScale: 2), AppLanguage.uz),
          (
            SceneLook(size: bigPhone, themeMode: ThemeMode.dark),
            AppLanguage.ru,
          ),
          (SceneLook(size: smallPhone, textScale: 1.3), AppLanguage.ru),
          (SceneLook(size: bigPhone), AppLanguage.en),
        ]) {
      final String name =
          '${scene.key}_${language.code}_${look.size.width.toInt()}_x${look.textScale}';
      testWidgets(name, (WidgetTester tester) async {
        final SemanticsHandle semantics = tester.ensureSemantics();
        final ShellWorld w = sceneWorld(language);
        await scene.value(tester, w, look);
        expect(tester.takeException(), isNull);
        await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
        await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
        if (look.textScale == 1) {
          await expectLater(tester, meetsGuideline(textContrastGuideline));
        }
        if (shotsFolder != null) await shoot(tester, name);
        await closeApp(tester, w);
        semantics.dispose();
      });
    }
  }
}
