import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:path_provider/path_provider.dart';

import 'photo_shrink.dart';

/// What the person was doing with photos, so that it can go on when Android closed the app under the camera.
class TrayState {
  const TrayState({
    required this.user,
    required this.store,
    required this.branch,
    required this.at,
    this.pages = const <PaperPhoto>[],
    this.key,
    this.retake,
  });

  final int user;
  final int store;
  final int branch;
  final DateTime at;

  /// The photos of a paper that is not sent yet, or has no answer yet.
  final List<PaperPhoto> pages;

  /// They were being sent with this key.
  final String? key;

  /// A failed photo of an open import was being taken again.
  final ({int import, int n})? retake;
}

abstract interface class PhotoTray {
  /// `null`: nothing was going on.
  Future<TrayState?> read();
  Future<void> keep(TrayState state);
  Future<void> drop();
}

/// In the app's own cache: no other app sees it, it is in no backup, and it is there only between the first photo and
/// the answer of the server.
class DiskPhotoTray implements PhotoTray {
  DiskPhotoTray({this._folder = getTemporaryDirectory});

  final Future<Directory> Function() _folder;
  Future<void> _last = Future<void>.value();

  /// The files of the pages that are written, by the page.
  final Map<PaperPhoto, String> _files = <PaperPhoto, String>{};
  int _next = 0;

  Future<Directory> _dir() async =>
      Directory('${(await _folder()).path}/stock_photos');

  /// One after another: a page is not removed while it is being written.
  Future<T?> _turn<T>(Future<T?> Function(Directory dir) work) {
    final Future<T?> mine = _last.then((void _) async {
      try {
        return await work(await _dir());
      } on Object {
        // Without room, or after a file somebody changed: the photos are in the memory all the same
        return null;
      }
    });
    _last = mine;
    return mine;
  }

  @override
  Future<TrayState?> read() => _turn<TrayState>((Directory dir) async {
    final File list = File('${dir.path}/list.json');
    if (!list.existsSync()) return null;
    final Map<String, Object?> j =
        jsonDecode(await list.readAsString()) as Map<String, Object?>;
    final List<PaperPhoto> pages = <PaperPhoto>[];
    for (final Object? raw in j['pages']! as List<Object?>) {
      final Map<String, Object?> page = raw! as Map<String, Object?>;
      final String name = page['file']! as String;
      final Uint8List jpeg = await File('${dir.path}/$name').readAsBytes();
      final PaperPhoto photo = PaperPhoto(jpeg, isSmall: page['small'] == true);
      _files[photo] = name;
      pages.add(photo);
    }
    final List<Object?>? retake = j['retake'] as List<Object?>?;
    return TrayState(
      user: j['user']! as int,
      store: j['store']! as int,
      branch: j['branch']! as int,
      at: DateTime.parse(j['at']! as String),
      pages: pages,
      key: j['key'] as String?,
      retake: retake == null
          ? null
          : (import: retake[0]! as int, n: retake[1]! as int),
    );
  });

  @override
  Future<void> keep(TrayState state) => _turn<void>((Directory dir) async {
    await dir.create(recursive: true);
    for (final PaperPhoto page in state.pages) {
      if (_files.containsKey(page)) continue;
      final String name = '${state.at.microsecondsSinceEpoch}_${_next++}.jpg';
      await File('${dir.path}/$name').writeAsBytes(page.jpeg);
      _files[page] = name;
    }
    final File written = File('${dir.path}/list.new');
    await written.writeAsString(
      jsonEncode(<String, Object?>{
        'user': state.user,
        'store': state.store,
        'branch': state.branch,
        'at': state.at.toUtc().toIso8601String(),
        'pages': <Object?>[
          for (final PaperPhoto page in state.pages)
            <String, Object?>{'file': _files[page], 'small': page.isSmall},
        ],
        'key': state.key,
        if (state.retake case (:final int import, :final int n))
          'retake': <int>[import, n],
      }),
      flush: true,
    );
    await written.rename('${dir.path}/list.json');
    for (final PaperPhoto page in _files.keys.toList()) {
      if (state.pages.contains(page)) continue;
      await File('${dir.path}/${_files.remove(page)}').delete();
    }
  });

  @override
  Future<void> drop() => _turn<void>((Directory dir) async {
    _files.clear();
    if (dir.existsSync()) await dir.delete(recursive: true);
  });
}
