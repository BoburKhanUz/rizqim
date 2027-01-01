import 'dart:io';

import 'package:flutter/services.dart';
import 'package:image_picker_android/image_picker_android.dart';
import 'package:image_picker_platform_interface/image_picker_platform_interface.dart';
import 'package:path_provider/path_provider.dart';

import 'photo_shrink.dart';

/// A photo that was taken or chosen, still to be made ready.
abstract interface class PickedPhoto {
  /// Makes it ready and leaves no copy of it on the phone. Throws [UnreadablePhoto].
  Future<PaperPhoto> open();

  /// Not wanted: no copy stays either.
  Future<void> drop();
}

/// The camera does not open: there is none, or the phone does not let it.
class CameraMissing implements Exception {
  const CameraMissing();
}

/// The phone did not open the camera or the gallery, and will not until the app is started again.
class PickerStuck implements Exception {
  const PickerStuck();
}

/// Where photos come from. An empty answer: the person changed their mind.
abstract interface class PhotoSource {
  /// Throws [CameraMissing], [PickerStuck].
  Future<List<PickedPhoto>> take();

  /// At most [max] are asked for; an old phone's picker may give more. Throws [UnreadablePhoto], [PickerStuck].
  Future<List<PickedPhoto>> choose(int max);

  /// What was taken or chosen when Android had closed the app meanwhile; asked once, at the start.
  Future<List<PickedPhoto>> lost();

  /// No copy of any photo stays, also of those given out.
  Future<void> clear();
}

/// The phone's camera app and the system's photo picker: neither needs a permission.
class PhonePhotoSource implements PhotoSource {
  PhonePhotoSource({
    ImagePickerAndroid? picker,
    this._folder = getTemporaryDirectory,
  }) : _picker = (picker ?? ImagePickerAndroid())..useAndroidPhotoPicker = true;

  final ImagePickerAndroid _picker;
  final Future<Directory> Function() _folder;

  /// The copies that were given out and are still to be opened or dropped.
  final Set<String> _out = <String>{};
  bool _stuck = false;

  @override
  Future<List<PickedPhoto>> take() => _ask(
    () => _picker.getImageFromSource(source: ImageSource.camera),
    (XFile? file) => <XFile>[?file],
  );

  @override
  Future<List<PickedPhoto>> choose(int max) => max < 2
      ? _ask(
          () => _picker.getImageFromSource(source: ImageSource.gallery),
          (XFile? file) => <XFile>[?file],
        )
      : _ask(
          () => _picker.getMultiImageWithOptions(
            options: MultiImagePickerOptions(limit: max),
          ),
          (List<XFile> files) => files,
        );

  Future<List<PickedPhoto>> _ask<T>(
    Future<T> Function() open,
    List<XFile> Function(T answer) filesOf,
  ) async {
    try {
      final List<XFile> files = filesOf(await open());
      // The picker leaves the empty file it gave to the camera
      if (files.isEmpty) await _sweep();
      return _give(files);
    } on PlatformException catch (e) {
      switch (e.code) {
        // It is open already: a second press
        case 'already_active' when !_stuck:
          return const <PickedPhoto>[];
        case 'no_available_camera' || 'camera_access_denied':
          throw const CameraMissing();
        case 'no_valid_image_uri' || 'missing_valid_image_uri':
          await _sweep();
          throw const UnreadablePhoto();
        default:
          // image_picker_android does not take back a launch that threw: from now on it says "already active"
          _stuck = true;
          throw const PickerStuck();
      }
    }
  }

  List<PickedPhoto> _give(Iterable<XFile> files) => <PickedPhoto>[
    for (final XFile file in files) _File(file.path, _out),
  ];

  @override
  Future<List<PickedPhoto>> lost() async {
    List<PickedPhoto> found = const <PickedPhoto>[];
    try {
      final LostDataResponse lost = await _picker.getLostData();
      found = _give(lost.files ?? <XFile>[?lost.file]);
    } on PlatformException {
      // Nothing to get back
    }
    await _sweep();
    return found;
  }

  @override
  Future<void> clear() {
    _out.clear();
    return _sweep();
  }

  /// The picker's copies nobody will ask for: of a cancelled camera, of an app that was closed.
  Future<void> _sweep() async {
    try {
      await for (final FileSystemEntity e in (await _folder()).list()) {
        final String name = e.uri.pathSegments.lastWhere(
          (String s) => s.isNotEmpty,
        );
        final bool copy = e is Directory
            ? _copyFolder.hasMatch(name)
            : _cameraFile.hasMatch(name);
        if (copy && !_out.any((String path) => path.startsWith(e.path))) {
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
  _File(this.path, this._out) {
    _out.add(path);
  }

  final String path;
  final Set<String> _out;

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
    _out.remove(path);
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
