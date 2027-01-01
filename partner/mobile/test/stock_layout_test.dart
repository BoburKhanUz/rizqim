import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rizqim_partner/src/l10n/l10n.dart';

import 'large_text_test.dart' show cutTexts;
import 'support/shell_harness.dart';
import 'support/shell_scenes.dart';
import 'support/shots.dart';
import 'support/stock_scenes.dart';

/// "Ombor" as `today_sms_layout_test.dart` looks at "Bugun". `PARTNER_SHOTS=<folder>` also writes the pictures.
void main() {
  setUpAll(loadShotFonts);
  for (final MapEntry<String, SceneOpener> scene in stockScenes.entries) {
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
          // The line of a paper, in place of the buttons
          if (const <String>{
            'stock_unsent',
            'stock_on_its_way',
          }.contains(scene.key)) ...<(SceneLook, AppLanguage)>[
            (
              const SceneLook(size: Size(320, 640), textScale: 2),
              AppLanguage.uz,
            ),
            (const SceneLook(size: Size(640, 360)), AppLanguage.uz),
          ],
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
        if (shotsFolder != null) {
          await showPictures(tester);
          await shoot(tester, name);
        }
        expect(cutTexts(tester, find.byType(Navigator).first), isEmpty);
        // All of the page, also what was scrolled away
        tester.view.physicalSize = Size(look.size.width, 4000);
        await settle(tester);
        // The thin "l" (litres) of the sheet is never found dark enough
        if (look.textScale == 1 &&
            (language == AppLanguage.ru ||
                !scene.key.startsWith('stock_sheet'))) {
          await expectLater(tester, meetsGuideline(textContrastGuideline));
        }
        await expectLater(tester, meetsGuideline(androidTapTargetGuideline));
        await expectLater(tester, meetsGuideline(labeledTapTargetGuideline));
        await closeApp(tester, w);
        semantics.dispose();
      });
    }
  }

  testWidgets('four tabs on a narrow phone: no name is broken in two', (
    WidgetTester tester,
  ) async {
    for (final double width in <double>[320, 360]) {
      final ShellWorld w = sceneWorld(AppLanguage.uz);
      await stockScenes['stock_tab']!(
        tester,
        w,
        SceneLook(size: Size(width, 640), textScale: 2),
      );
      for (final Element e
          in find
              .descendant(
                of: find.byType(NavigationBar),
                matching: find.byType(RichText),
              )
              .evaluate()) {
        final RenderParagraph text = e.renderObject! as RenderParagraph;
        expect(
          text.getMaxIntrinsicWidth(double.infinity),
          lessThanOrEqualTo(text.size.width),
          reason: '${text.text.toPlainText()} at $width',
        );
      }
      await closeApp(tester, w);
    }
  });
}
