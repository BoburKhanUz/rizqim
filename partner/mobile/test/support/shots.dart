import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

/// `PARTNER_SHOTS=<folder>` writes a picture of every scene in a readable font, for looking at; nothing is compared.
final String? shotsFolder = Platform.environment['PARTNER_SHOTS'];

Future<void> loadShotFonts() async {
  final String fonts =
      '${Platform.environment['FLUTTER_ROOT'] ?? '/opt/flutter'}'
      '/bin/cache/artifacts/material_fonts';
  Future<ByteData> read(String f) async =>
      ByteData.sublistView(File('$fonts/$f').readAsBytesSync());
  final FontLoader roboto = FontLoader('Roboto');
  for (final String w in <String>['Regular', 'Medium', 'Bold', 'Black']) {
    roboto.addFont(read('Roboto-$w.ttf'));
  }
  await roboto.load();
  await (FontLoader(
    'MaterialIcons',
  )..addFont(read('MaterialIcons-Regular.otf'))).load();
}

/// Styles without a family (buttons, titles) fall back to the squares of the test font: a phone has its own font.
InlineSpan _readable(InlineSpan span) => span is! TextSpan
    ? span
    : TextSpan(
        text: span.text,
        style: span.style?.fontFamily == null
            ? (span.style ?? const TextStyle()).copyWith(fontFamily: 'Roboto')
            : span.style,
        children: <InlineSpan>[
          for (final InlineSpan s in span.children ?? const <InlineSpan>[])
            _readable(s),
        ],
      );

/// Every text on the screen in the font of a phone, laid out with it.
Future<void> makeReadable(WidgetTester tester) async {
  for (final RenderObject o in tester.allRenderObjects) {
    if (o is RenderParagraph) o.text = _readable(o.text);
  }
  await tester.pump();
}

Future<void> shoot(WidgetTester tester, String name) async {
  await makeReadable(tester);
  final RenderView view = tester.binding.renderViews.first;
  // The layer is what the scene of the frame was made of
  // ignore: invalid_use_of_protected_member
  final OffsetLayer layer = view.layer! as OffsetLayer;
  await tester.runAsync(() async {
    final ui.Image image = await layer.toImage(view.paintBounds);
    final ByteData? png = await image.toByteData(
      format: ui.ImageByteFormat.png,
    );
    image.dispose();
    File('$shotsFolder/$name.png')
      ..createSync(recursive: true)
      ..writeAsBytesSync(png!.buffer.asUint8List());
  });
}
