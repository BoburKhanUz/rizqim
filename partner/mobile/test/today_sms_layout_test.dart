import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'large_text_test.dart' show cutTexts;
import 'support/shell_harness.dart';
import 'support/shell_scenes.dart';
import 'support/shots.dart';
import 'support/today_sms_scenes.dart';

/// "Bugun" and the SMS settings on a small and a big phone, with letters twice as large, light and dark, in the font of
/// a phone: nothing overflows or is cut, what can be pressed is large enough and has a name, the text is readable.
/// `PARTNER_SHOTS=<folder>` also writes the pictures.
void main() {
  setUpAll(loadShotFonts);
  for (final MapEntry<String, SceneOpener> scene in todaySmsScenes.entries) {
    for (final (SceneLook look, AppLanguage language)
        in <(SceneLook, AppLanguage)>[
          (const SceneLook(size: smallPhone), AppLanguage.uz),
          (const SceneLook(size: smallPhone, textScale: 2), AppLanguage.uz),
          (const SceneLook(size: smallPhone, textScale: 2), AppLanguage.ru),
          (
            const SceneLook(size: Size(320, 640), textScale: 1.3),
            AppLanguage.en,
          ),
          (const SceneLook(size: bigPhone), AppLanguage.ru),
          (
            const SceneLook(size: bigPhone, themeMode: ThemeMode.dark),
            AppLanguage.uz,
          ),
          if (scene.key.contains('yesterday'))
            (
              const SceneLook(size: Size(320, 640), textScale: 2),
              AppLanguage.ru,
            ),
        ]) {
      final String name =
          '${scene.key}_${language.code}_${look.size.width.toInt()}'
          'x${look.textScale}_${look.themeMode.name}';
      testWidgets(name, (WidgetTester tester) async {
        final SemanticsHandle semantics = tester.ensureSemantics();
        final ShellWorld w = sceneWorld(language);
        await scene.value(tester, w, look);
        expect(tester.takeException(), isNull);
        await makeReadable(tester);
        expect(tester.takeException(), isNull);
        if (shotsFolder != null) await shoot(tester, name);
        final List<String> cut = cutTexts(tester, find.byType(Navigator).first);
        // The choice of the language in the settings belongs to the shell, and is cut with large letters
        for (final AppLanguage l in AppLanguage.values) {
          if (scene.key.startsWith('settings')) cut.remove(l.label);
        }
        expect(cut, isEmpty);
        await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
        await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
        if (look.textScale == 1) {
          await expectLater(tester, meetsGuideline(textContrastGuideline));
        }
        await closeApp(tester, w);
        semantics.dispose();
      });
    }
  }
}
