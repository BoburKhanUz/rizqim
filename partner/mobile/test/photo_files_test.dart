import 'dart:io';

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image/image.dart' as img;
import 'package:image_picker_android/image_picker_android.dart';
import 'package:image_picker_platform_interface/image_picker_platform_interface.dart';
import 'package:rizqim_partner/src/features/stock/photos/photo_shrink.dart';
import 'package:rizqim_partner/src/features/stock/photos/photo_source.dart';
import 'package:rizqim_partner/src/features/stock/photos/photo_tray.dart';

/// A photo that is red in its upper left corner.
img.Image _paper(int width, int height) {
  final img.Image image = img.Image(width: width, height: height);
  img.fill(image, color: img.ColorRgb8(240, 240, 240));
  img.fillRect(
    image,
    x1: 0,
    y1: 0,
    x2: width ~/ 4,
    y2: height ~/ 4,
    color: img.ColorRgb8(220, 20, 20),
  );
  return image;
}

bool _isRed(img.Image image, double x, double y) {
  final img.Pixel p = image.getPixel(
    (image.width * x).round(),
    (image.height * y).round(),
  );
  return p.r > 150 && p.g < 90;
}

class _Picker extends ImagePickerAndroid {
  List<XFile> files = <XFile>[];
  List<XFile> waiting = <XFile>[];
  String? fails;
  int? limit;

  @override
  Future<XFile?> getImageFromSource({
    required ImageSource source,
    ImagePickerOptions options = const ImagePickerOptions(),
  }) async {
    if (fails != null) throw PlatformException(code: fails!);
    return files.firstOrNull;
  }

  @override
  Future<List<XFile>> getMultiImageWithOptions({
    MultiImagePickerOptions options = const MultiImagePickerOptions(),
  }) async {
    if (fails != null) throw PlatformException(code: fails!);
    limit = options.limit;
    return files;
  }

  @override
  Future<LostDataResponse> getLostData() async => waiting.isEmpty
      ? LostDataResponse.empty()
      : LostDataResponse(file: waiting.last, files: waiting);
}

const String _uuid = '0f8fad5b-d9cb-469f-a165-70867728950e';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  group('made smaller', () {
    test('at most 2576 on the long side, a JPEG, never enlarged', () async {
      final PaperPhoto big = await shrinkPhoto(
        img.encodeJpg(_paper(3200, 2400)),
      );
      final img.Image sent = img.decodeJpg(big.jpeg)!;
      expect((sent.width, sent.height), (2576, 1932));
      expect(big.isSmall, isFalse);
      // Of a long receipt only a narrow picture is left
      final PaperPhoto long = await shrinkPhoto(
        img.encodeJpg(_paper(1080, 9000)),
      );
      expect(long.isSmall, isTrue);
      final PaperPhoto little = await shrinkPhoto(
        img.encodePng(_paper(600, 800)),
      );
      final img.Image same = img.decodeJpg(little.jpeg)!;
      expect((same.width, same.height), (600, 800));
      expect(little.isSmall, isTrue);
    });

    test('upright, and without what the camera wrote into it', () async {
      // Held sideways: the camera writes the picture as it is and how to turn it
      final img.Image lying = _paper(1200, 1000);
      lying.exif.imageIfd.orientation = 6;
      lying.exif.gpsIfd.data[1] = img.IfdValueAscii('N-secret-place');
      final Uint8List file = img.encodeJpg(lying);
      expect(String.fromCharCodes(file), contains('N-secret-place'));
      final PaperPhoto photo = await shrinkPhoto(file);
      final img.Image sent = img.decodeJpg(photo.jpeg)!;
      expect((sent.width, sent.height), (1000, 1200));
      expect(_isRed(sent, 0.9, 0.1), isTrue);
      expect(_isRed(sent, 0.1, 0.1), isFalse);
      expect(String.fromCharCodes(photo.jpeg), isNot(contains('secret')));
      expect(sent.exif.imageIfd.orientation, isNull);
    });

    test('on white where the picture has nothing', () async {
      final PaperPhoto photo = await shrinkPhoto(
        img.encodePng(img.Image(width: 20, height: 20, numChannels: 4)),
      );
      expect(img.decodeJpg(photo.jpeg)!.getPixel(10, 10).r, greaterThan(250));
    });

    test('a worse quality and then a smaller size until it fits', () async {
      final img.Image noise = img.noise(_paper(1800, 1500), 90);
      final Uint8List file = img.encodeJpg(noise);
      final PaperPhoto roomy = await shrinkPhoto(file);
      final PaperPhoto tight = await shrinkPhoto(
        file,
        limit: roomy.jpeg.length ~/ 2,
      );
      expect(tight.jpeg.length, lessThanOrEqualTo(roomy.jpeg.length ~/ 2));
      await expectLater(
        shrinkPhoto(file, limit: 1000),
        throwsA(isA<UnreadablePhoto>()),
      );
    });

    test('what is no picture is said to be none', () {
      expect(
        shrinkPhoto(Uint8List.fromList(<int>[1, 2, 3])),
        throwsA(isA<UnreadablePhoto>()),
      );
    });
  });

  group('the phone', () {
    late Directory cache;
    late _Picker picker;
    late PhonePhotoSource source;
    setUp(() {
      cache = Directory.systemTemp.createTempSync('ombor');
      addTearDown(() => cache.deleteSync(recursive: true));
      picker = _Picker();
      source = PhonePhotoSource(picker: picker, folder: () async => cache);
    });
    XFile file(String path, [List<int>? bytes]) {
      final File f = File('${cache.path}/$path')
        ..createSync(recursive: true)
        ..writeAsBytesSync(bytes ?? img.encodeJpg(_paper(40, 30)));
      return XFile(f.path);
    }

    List<String> left() => <String>[
      for (final FileSystemEntity e in cache.listSync(recursive: true))
        if (e is File) e.path.substring(cache.path.length + 1),
    ];

    test(
      "the system's picker is asked, and only for what is missing",
      () async {
        expect(picker.useAndroidPhotoPicker, isTrue);
        picker.files = <XFile>[file('$_uuid/a.jpg'), file('other/b.jpg')];
        expect(await source.choose(3), hasLength(2));
        expect(picker.limit, 3);
        expect(await source.choose(1), hasLength(1));
      },
    );

    test('no copy of a photo stays, readable or not', () async {
      picker.files = <XFile>[
        file('$_uuid/a.jpg'),
        file('${_uuid}123.jpg', <int>[1]),
      ];
      final List<PickedPhoto> picked = await source.choose(4);
      await picked.first.open();
      await expectLater(picked.last.open(), throwsA(isA<UnreadablePhoto>()));
      expect(left(), isEmpty);
      expect(Directory('${cache.path}/$_uuid').existsSync(), isFalse);
    });

    test('a cancelled camera leaves nothing, a missing one says so', () async {
      file('${_uuid}77.jpg', <int>[]);
      file('image_cache.jpg');
      expect(await source.take(), isEmpty);
      expect(left(), <String>['image_cache.jpg']);
      picker.fails = 'no_available_camera';
      await expectLater(source.take(), throwsA(isA<CameraMissing>()));
      picker.fails = 'already_active';
      expect(await source.take(), isEmpty);
      expect(await source.choose(4), isEmpty);
    });

    test(
      'a cancelled camera takes nothing from who is still at work',
      () async {
        picker.files = <XFile>[file('$_uuid/a.jpg'), file('${_uuid}8.jpg')];
        final List<PickedPhoto> picked = await source.choose(4);
        picker.files = <XFile>[];
        file('${_uuid}77.jpg', <int>[]);
        expect(await source.take(), isEmpty);
        expect(
          left(),
          unorderedEquals(<String>['$_uuid/a.jpg', '${_uuid}8.jpg']),
        );
        await picked.first.open();
        await picked.last.drop();
        expect(left(), isEmpty);
        // Signed out: also from them
        picker.files = <XFile>[file('$_uuid/a.jpg')];
        await source.choose(4);
        await source.clear();
        expect(left(), isEmpty);
      },
    );

    test('a gallery that gives nothing says why', () async {
      file('$_uuid/a.jpg');
      for (final String code in const <String>[
        'no_valid_image_uri',
        'missing_valid_image_uri',
      ]) {
        picker.fails = code;
        await expectLater(source.choose(4), throwsA(isA<UnreadablePhoto>()));
      }
      expect(left(), isEmpty);
      // The plugin forgets to take back a launch that failed, and says "already active" until the app is closed
      picker.fails = 'ActivityNotFoundException';
      await expectLater(source.choose(4), throwsA(isA<PickerStuck>()));
      picker.fails = 'already_active';
      await expectLater(source.choose(4), throwsA(isA<PickerStuck>()));
      await expectLater(source.take(), throwsA(isA<PickerStuck>()));
    });

    test(
      'what came while the app was closed is found, the rest is swept',
      () async {
        file('${_uuid}5.jpg');
        picker.waiting = <XFile>[file('${_uuid}6.jpg')];
        expect(await source.lost(), hasLength(1));
        expect(left(), <String>['${_uuid}6.jpg']);
      },
    );

    test('the tray comes back as it was, page by page', () async {
      final DateTime at = DateTime.utc(2026, 12, 30, 8);
      final PaperPhoto a = PaperPhoto(Uint8List.fromList(<int>[1, 2]));
      final PaperPhoto b = PaperPhoto(
        Uint8List.fromList(<int>[3]),
        isSmall: true,
      );
      TrayState state(
        List<PaperPhoto> pages, {
        int branch = 12,
        ({String key, DateTime at})? sent,
        bool picking = false,
        ({int import, int n})? retake,
      }) => TrayState(
        user: 30,
        store: 7,
        branch: branch,
        at: at,
        pages: pages,
        sent: sent,
        picking: picking,
        retake: retake,
      );
      DiskPhotoTray tray() => DiskPhotoTray(folder: () async => cache);
      final DiskPhotoTray first = tray();
      expect(await first.read(), isEmpty);
      await Future.wait(<Future<void>>[
        first.keep(state(<PaperPhoto>[a])),
        first.keep(state(<PaperPhoto>[a, b])),
        first.keep(
          state(<PaperPhoto>[b], sent: (key: 'k', at: at), picking: true),
        ),
      ]);
      // One page and the list
      expect(left(), hasLength(2));
      final DiskPhotoTray second = tray();
      final TrayState back = (await second.read()).single;
      expect((back.user, back.store, back.branch, back.at), (30, 7, 12, at));
      expect(back.pages.single.jpeg, <int>[3]);
      expect(back.pages.single.isSmall, isTrue);
      expect((back.sent, back.picking), ((key: 'k', at: at), true));
      // The end of one branch's paper leaves the other's alone
      await second.keep(state(<PaperPhoto>[a], branch: 13));
      await second.drop(13);
      expect(left(), hasLength(2));
      // Pages that were read are not written again, and can be taken away
      await second.keep(state(<PaperPhoto>[], retake: (import: 5, n: 2)));
      expect(left(), <String>['stock_photos/12/list.json']);
      expect((await tray().read()).single.retake, (import: 5, n: 2));
      // Half written or changed: nothing was going on, and the others are there
      await second.keep(state(<PaperPhoto>[b], branch: 13));
      file('stock_photos/12/list.json', <int>[123]);
      expect((await tray().read()).single.branch, 13);
      expect(left(), hasLength(2));
      await second.clear();
      expect(left(), isEmpty);
    });
  });
}
