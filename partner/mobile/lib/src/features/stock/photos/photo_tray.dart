import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:path_provider/path_provider.dart';

import 'photo_shrink.dart';

/// What the person was doing with photos, so that it can go on when Android closed the app under the camera.
class TrayState {
  const TrayState({
    required this.id,
    required this.user,
    required this.store,
    required this.branch,
    required this.at,
    this.pages = const <PaperPhoto>[],
    this.key,
    this.waits = false,
    this.retake,
  });

  /// Each paper has a place of its own in the tray: the end of one leaves the others alone.
  final String id;
  final int user;
  final int store;
  final int branch;
  final DateTime at;

  /// The photos of a paper that is not sent yet, or has no answer yet.
  final List<PaperPhoto> pages;

  /// They were sent with this key, and nobody knows whether they arrived.
  final String? key;

  /// They were left and did not go through: the section says so, and nothing opens by itself.
  final bool waits;

  /// A failed photo of an open import was being taken again.
  final ({int import, int n})? retake;
}

abstract interface class PhotoTray {
  Future<List<TrayState>> read();
  Future<void> keep(TrayState state);
  Future<void> drop(String id);
  Future<void> clear();
}

/// In the app's own cache: no other app sees it, it is in no backup, and it is there only between the first photo and
/// the answer of the server.
class DiskPhotoTray implements PhotoTray {
  DiskPhotoTray({this._folder = getTemporaryDirectory});

  final Future<Directory> Function() _folder;
  Future<void> _last = Future<void>.value();

  /// The files of the pages that are written, by the paper and the page.
  final Map<String, Map<PaperPhoto, String>> _files =
      <String, Map<PaperPhoto, String>>{};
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
  Future<List<TrayState>> read() async =>
      await _turn<List<TrayState>>((Directory dir) async {
        final List<TrayState> all = <TrayState>[];
        if (!dir.existsSync()) return all;
        for (final FileSystemEntity one in dir.listSync()) {
          try {
            all.add(await _read(Directory(one.path)));
          } on Object {
            // Half written or changed: nothing was going on
            await one.delete(recursive: true);
          }
        }
        return all;
      }) ??
      <TrayState>[];

  Future<TrayState> _read(Directory dir) async {
    final Map<String, Object?> j = jsonDecode(
      await File('${dir.path}/list.json').readAsString(),
    ) as Map<String, Object?>;
    final String id = j['id']! as String;
    final Map<PaperPhoto, String> files = _files[id] = <PaperPhoto, String>{};
    for (final Object? raw in j['pages']! as List<Object?>) {
      final Map<String, Object?> page = raw! as Map<String, Object?>;
      final String name = page['file']! as String;
      final Uint8List jpeg = await File('${dir.path}/$name').readAsBytes();
      files[PaperPhoto(jpeg, isSmall: page['small'] == true)] = name;
    }
    final List<Object?>? retake = j['retake'] as List<Object?>?;
    return TrayState(
      id: id,
      user: j['user']! as int,
      store: j['store']! as int,
      branch: j['branch']! as int,
      at: DateTime.parse(j['at']! as String),
      pages: files.keys.toList(),
      key: j['key'] as String?,
      waits: j['waits'] == true,
      retake: retake == null
          ? null
          : (import: retake[0]! as int, n: retake[1]! as int),
    );
  }

  @override
  Future<void> keep(TrayState state) => _turn<void>((Directory all) async {
    final Directory dir = Directory('${all.path}/${state.id}');
    final Map<PaperPhoto, String> files = _files[state.id] ??=
        <PaperPhoto, String>{};
    await dir.create(recursive: true);
    for (final PaperPhoto page in state.pages) {
      if (files.containsKey(page)) continue;
      final String name = '${state.at.microsecondsSinceEpoch}_${_next++}.jpg';
      await File('${dir.path}/$name').writeAsBytes(page.jpeg);
      files[page] = name;
    }
    final File written = File('${dir.path}/list.new');
    await written.writeAsString(
      jsonEncode(<String, Object?>{
        'id': state.id,
        'user': state.user,
        'store': state.store,
        'branch': state.branch,
        'at': state.at.toUtc().toIso8601String(),
        'pages': <Object?>[
          for (final PaperPhoto page in state.pages)
            <String, Object?>{'file': files[page], 'small': page.isSmall},
        ],
        'key': state.key,
        'waits': state.waits,
        if (state.retake case (:final int import, :final int n))
          'retake': <int>[import, n],
      }),
      flush: true,
    );
    await written.rename('${dir.path}/list.json');
    for (final PaperPhoto page in files.keys.toList()) {
      if (state.pages.contains(page)) continue;
      await File('${dir.path}/${files.remove(page)}').delete();
    }
  });

  @override
  Future<void> drop(String id) => _turn<void>((Directory all) async {
    _files.remove(id);
    final Directory dir = Directory('${all.path}/$id');
    if (dir.existsSync()) await dir.delete(recursive: true);
  });

  @override
  Future<void> clear() => _turn<void>((Directory dir) async {
    _files.clear();
    if (dir.existsSync()) await dir.delete(recursive: true);
  });
}
