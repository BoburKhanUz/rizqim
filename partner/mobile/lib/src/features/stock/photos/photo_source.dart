import 'dart:io';

import 'package:flutter/services.dart';
import 'package:image_picker_android/image_picker_android.dart';
import 'package:image_picker_platform_interface/image_picker_platform_interface.dart';
import 'package:path_provider/path_provider.dart';

import 'photo_shrink.dart';

/// A photo that was taken or chosen, still to be made ready.
abstract interface class PickedPhoto {
  /// What a message calls it.
  String get name;

  /// Makes it ready and leaves no copy of it on the phone. Throws [UnreadablePhoto].
  Future<PaperPhoto> open();

  /// Not wanted: no copy stays either.
  Future<void> drop();
}

/// The camera does not open: there is none, or the phone does not let it.
class CameraMissing implements Exception {
  const CameraMissing();
}

/// Where photos come from. An empty answer: the person changed their mind.
abstract interface class PhotoSource {
  /// Throws [CameraMissing].
  Future<List<PickedPhoto>> take();

  /// At most [max] are asked for; an old phone's picker may give more.
  Future<List<PickedPhoto>> choose(int max);

  /// What was taken or chosen when Android had closed the app meanwhile; asked once, at the start.
  Future<List<PickedPhoto>> lost();
}

/// The phone's camera app and the system's photo picker: neither needs a permission.
class PhonePhotoSource implements PhotoSource {
  PhonePhotoSource({
    ImagePickerAndroid? picker,
    this._folder = getTemporaryDirectory,
  }) : _picker = (picker ?? ImagePickerAndroid())..useAndroidPhotoPicker = true;

  final ImagePickerAndroid _picker;
  final Future<Directory> Function() _folder;

  @override
  Future<List<PickedPhoto>> take() async {
    final XFile? file;
    try {
      file = await _picker.getImageFromSource(source: ImageSource.camera);
    } on PlatformException catch (e) {
      // The camera is open already: a second press
      if (e.code == 'already_active') return const <PickedPhoto>[];
      throw const CameraMissing();
    }
    if (file != null) return <PickedPhoto>[_File(file)];
    // The picker leaves the empty file it gave to the camera
    await _sweep();
    return const <PickedPhoto>[];
  }

  @override
  Future<List<PickedPhoto>> choose(int max) async {
    try {
      if (max < 2) {
        final XFile? file = await _picker.getImageFromSource(
          source: ImageSource.gallery,
        );
        return <PickedPhoto>[if (file != null) _File(file)];
      }
      return <PickedPhoto>[
        for (final XFile f in await _picker.getMultiImageWithOptions(
          options: MultiImagePickerOptions(limit: max),
        ))
          _File(f),
      ];
    } on PlatformException {
      return const <PickedPhoto>[];
    }
  }

  @override
  Future<List<PickedPhoto>> lost() async {
    List<PickedPhoto> found = const <PickedPhoto>[];
    try {
      final LostDataResponse lost = await _picker.getLostData();
      found = <PickedPhoto>[
        for (final XFile f
            in lost.files ?? <XFile>[if (lost.file != null) lost.file!])
          _File(f),
      ];
    } on PlatformException {
      // Nothing to get back
    }
    await _sweep(
      but: <String>{for (final PickedPhoto p in found) (p as _File).path},
    );
    return found;
  }

  /// The picker's copies nobody will ask for: of a cancelled camera, of an app that was closed.
  Future<void> _sweep({Set<String> but = const <String>{}}) async {
    try {
      await for (final FileSystemEntity e in (await _folder()).list()) {
        final String name = e.uri.pathSegments.lastWhere(
          (String s) => s.isNotEmpty,
        );
        final bool copy = e is Directory
            ? _copyFolder.hasMatch(name)
            : _cameraFile.hasMatch(name);
        if (copy && !but.any((String path) => path.startsWith(e.path))) {
          await e.delete(recursive: true);
        }
      }
    } on FileSystemException {
      // The system empties the cache itself when it needs the room
    }
  }
}

// How image_picker_android names them in the cache: a camera's file, and a folder for each photo of the gallery
const String _uuid = r'^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}';
final RegExp _cameraFile = RegExp('$_uuid\\d*\\.jpg\$');
final RegExp _copyFolder = RegExp('$_uuid\$');

class _File implements PickedPhoto {
  _File(this._file);

  final XFile _file;

  String get path => _file.path;

  @override
  String get name => _file.name;

  @override
  Future<PaperPhoto> open() async {
    try {
      return await shrinkPhoto(await File(path).readAsBytes());
    } on FileSystemException {
      throw const UnreadablePhoto();
    } finally {
      await drop();
    }
  }

  @override
  Future<void> drop() async {
    final File file = File(path);
    final bool alone = _copyFolder.hasMatch(
      file.parent.uri.pathSegments.lastWhere(
        (String s) => s.isNotEmpty,
        orElse: () => '',
      ),
    );
    try {
      await (alone ? file.parent : file).delete(recursive: true);
    } on FileSystemException {
      // Gone already
    }
  }
}
