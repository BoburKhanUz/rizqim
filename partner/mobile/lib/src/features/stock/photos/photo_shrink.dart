import 'dart:isolate';
import 'dart:math' as math;
import 'dart:typed_data';
import 'dart:ui' as ui;

import 'package:image/image.dart' as img;

/// A photo as it is sent: a JPEG under 2 MB, upright, at most 2576 px on the long side, without what the camera wrote
/// into it (the place, the time). The panel's `photo/shrink.ts` in Dart, with the same numbers.
class PaperPhoto {
  const PaperPhoto(this.jpeg, {this.isSmall = false});

  final Uint8List jpeg;

  /// Narrower than small letters need.
  final bool isSmall;
}

class UnreadablePhoto implements Exception {
  const UnreadablePhoto();
}

const int _maxSide = 2576;
const int _maxBytes = 1900000;
const int _smallSide = 900;

ui.Size _fit(int width, int height, int side) {
  final double scale = math.min(1, side / math.max(width, height));
  return ui.Size(
    math.max(1, (width * scale).round()).toDouble(),
    math.max(1, (height * scale).round()).toDouble(),
  );
}

/// The phone itself opens the file, whatever it can show (HEIC from Android 9). Throws [UnreadablePhoto].
Future<PaperPhoto> shrinkPhoto(Uint8List file, {int limit = _maxBytes}) async {
  ui.Image? image;
  try {
    // Read at the size it is sent in: 50 million pixels of a camera do not fit into the memory of a cheap phone
    final ui.Codec codec = await ui.instantiateImageCodecWithSize(
      await ui.ImmutableBuffer.fromUint8List(file),
      getTargetSize: (int width, int height) {
        final ui.Size size = _fit(width, height, _maxSide);
        return ui.TargetImageSize(
          width: size.width.toInt(),
          height: size.height.toInt(),
        );
      },
    );
    image = (await codec.getNextFrame()).image;
    codec.dispose();
    for (final int side in const <int>[_maxSide, 2048, 1600]) {
      final (ByteData pixels, int width, int height) = await _draw(image, side);
      for (final int quality in const <int>[90, 80, 68]) {
        final Uint8List jpeg = await _encode(pixels, width, height, quality);
        if (jpeg.length <= limit) {
          // Of what is sent: a long receipt becomes a narrow picture
          return PaperPhoto(
            jpeg,
            isSmall: math.min(width, height) < _smallSide,
          );
        }
      }
    }
  } on Object {
    // Whatever the phone's decoder says of a broken file
  } finally {
    image?.dispose();
  }
  throw const UnreadablePhoto();
}

/// On white: a transparent picture has black letters on nothing.
Future<(ByteData, int, int)> _draw(ui.Image image, int side) async {
  final ui.Size size = _fit(image.width, image.height, side);
  final ui.PictureRecorder recorder = ui.PictureRecorder();
  ui.Canvas(recorder)
    ..drawColor(const ui.Color(0xFFFFFFFF), ui.BlendMode.src)
    ..drawImageRect(
      image,
      ui.Offset.zero & ui.Size(image.width.toDouble(), image.height.toDouble()),
      ui.Offset.zero & size,
      ui.Paint()..filterQuality = ui.FilterQuality.medium,
    );
  final ui.Picture picture = recorder.endRecording();
  final ui.Image drawn = await picture.toImage(
    size.width.toInt(),
    size.height.toInt(),
  );
  picture.dispose();
  final ByteData? pixels = await drawn.toByteData();
  drawn.dispose();
  return (pixels!, size.width.toInt(), size.height.toInt());
}

/// Off the thread of the screen.
Future<Uint8List> _encode(ByteData pixels, int width, int height, int quality) {
  final TransferableTypedData sent = TransferableTypedData.fromList(<TypedData>[
    pixels,
  ]);
  return Isolate.run(
    () => img.encodeJpg(
      img.Image.fromBytes(
        width: width,
        height: height,
        bytes: sent.materialize(),
        numChannels: 4,
      ),
      quality: quality,
      chroma: img.JpegChroma.yuv420,
    ),
  );
}
