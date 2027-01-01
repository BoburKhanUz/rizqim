import 'dart:typed_data';

import 'package:image/image.dart' as img;
import 'package:rizqim_partner/src/features/stock/photos/photo_shrink.dart';
import 'package:rizqim_partner/src/features/stock/photos/photo_source.dart';
import 'package:rizqim_partner/src/features/stock/photos/photo_tray.dart';

final Map<int, Uint8List> _papers = <int, Uint8List>{};

/// A photo of an invoice, each [n] another one.
Uint8List paperJpeg(int n) => _papers[n] ??= _draw(n);

Uint8List _draw(int n) {
  final img.Image paper = img.Image(width: 900, height: 1200);
  img.fill(paper, color: img.ColorRgb8(238, 233, 220));
  final img.Color ink = img.ColorRgb8(40, 46, 90);
  final img.Color rule = img.ColorRgb8(170, 165, 150);
  img.drawString(
    paper,
    'NAKLADNAYA  No 418 / $n',
    font: img.arial48,
    x: 70,
    y: 120,
    color: ink,
  );
  for (final (int i, String row) in const <String>[
    'Govyadina b/k          15 kg     1 530 000',
    'Ris lazer, 25 kg         2 mesh      900 000',
    'Maslo podsoln., 5 l      4 sht       340 000',
    'Luk repchatyy          28 kg        112 000',
    'Morkov                 30 kg        150 000',
    'Zelen                   2 puch       20 000',
    'Muka v/s, 50 kg          1 mesh      300 000',
  ].indexed) {
    final int y = 400 + i * 67;
    img.drawLine(
      paper,
      x1: 60,
      y1: y - 16,
      x2: 840,
      y2: y - 16,
      color: rule,
      thickness: 2,
    );
    img.drawString(paper, row, font: img.arial24, x: 70, y: y + 6, color: ink);
  }
  return img.encodeJpg(paper, quality: 60);
}

/// Stands in for a photo of the phone.
class FakePickedPhoto implements PickedPhoto {
  FakePickedPhoto(this.n, {this.isSmall = false}) : bad = false;
  FakePickedPhoto.bad() : n = 0, isSmall = false, bad = true;

  final int n;
  final bool isSmall;
  final bool bad;

  /// Its copy on the phone is deleted.
  bool gone = false;

  /// How long it takes to make it ready.
  Future<void>? wait;

  @override
  Future<PaperPhoto> open() async {
    await wait;
    gone = true;
    if (bad) throw const UnreadablePhoto();
    return PaperPhoto(paperJpeg(n), isSmall: isSmall);
  }

  @override
  Future<void> drop() async => gone = true;
}

class FakePhotoSource implements PhotoSource {
  int _serial = 0;

  /// What the camera and the gallery give next; `null`: left without a photo. When it is empty: one good photo.
  final List<List<FakePickedPhoto>> next = <List<FakePickedPhoto>>[];
  bool hasCamera = true;

  /// What Android kept of a camera that closed the app.
  List<FakePickedPhoto> lostPhotos = <FakePickedPhoto>[];
  final List<String> asked = <String>[];
  final List<FakePickedPhoto> given = <FakePickedPhoto>[];

  /// What it throws instead of a photo.
  Object? fails;

  /// Called while the camera or the gallery is open.
  Future<void> Function()? whileOpen;

  Future<List<PickedPhoto>> _give(String from) async {
    asked.add(from);
    await whileOpen?.call();
    if (fails case final Object e) throw e;
    final List<FakePickedPhoto> photos = next.isEmpty
        ? <FakePickedPhoto>[FakePickedPhoto(++_serial)]
        : next.removeAt(0);
    given.addAll(photos);
    return photos;
  }

  @override
  Future<List<PickedPhoto>> take() {
    if (!hasCamera) {
      asked.add('camera');
      throw const CameraMissing();
    }
    return _give('camera');
  }

  @override
  Future<List<PickedPhoto>> choose(int max) => _give('gallery:$max');

  @override
  Future<List<PickedPhoto>> lost() async {
    final List<FakePickedPhoto> photos = lostPhotos;
    lostPhotos = <FakePickedPhoto>[];
    given.addAll(photos);
    return photos;
  }

  @override
  Future<void> clear() async {
    for (final FakePickedPhoto photo in given) {
      photo.gone = true;
    }
  }
}

class MemoryPhotoTray implements PhotoTray {
  final Map<int, TrayState> states = <int, TrayState>{};

  /// The one of the only branch with something.
  TrayState? get state => states.values.singleOrNull;
  set state(TrayState? s) {
    states.clear();
    if (s != null) states[s.branch] = s;
  }

  @override
  Future<List<TrayState>> read() async => states.values.toList();

  @override
  Future<void> keep(TrayState s) async => states[s.branch] = s;

  @override
  Future<void> drop(int branch) async => states.remove(branch);

  @override
  Future<void> clear() async => states.clear();
}
