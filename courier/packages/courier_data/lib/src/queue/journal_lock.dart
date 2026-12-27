import 'dart:convert';
import 'dart:io';

import 'journal_codec.dart' show crc32;

/// The journal is open already: in another part of this app (a second Flutter engine) or in another process. Nothing
/// was read or changed. Close the other one, then open again.
class JournalInUseException implements Exception {
  const JournalInUseException(this.path);

  final String path;

  @override
  String toString() => 'JournalInUseException: $path is open already';
}

/// Held for as long as the journal in a folder is open: two writers of one file would each replace what the other
/// wrote.
///
/// A file lock does not do on its own: Linux gives it to the whole process, so a second engine of the same app would
/// get it too. On Linux and Android the lock is therefore a socket name of the kernel's own (an abstract Unix socket,
/// nothing on the disk, nobody can connect to do anything): the kernel gives a name out once, and takes it back when
/// the holder closes it, when its engine is shut down and when its process is killed. Where such names do not exist
/// (or the system refuses them) the file lock is what there is; it ends with the process as well.
class JournalLock {
  JournalLock._(this._socket, this._file);

  final RawServerSocket? _socket;
  final RandomAccessFile? _file;

  /// Throws [JournalInUseException] when somebody holds the journal of [directory].
  static Future<JournalLock> acquire(Directory directory) async {
    await directory.create(recursive: true);
    // The same folder by any path to it
    final String path = await directory.resolveSymbolicLinks();
    if (Platform.isLinux || Platform.isAndroid) {
      try {
        return JournalLock._(
          await RawServerSocket.bind(
            InternetAddress(_name(path), type: InternetAddressType.unix),
            0,
          ),
          null,
        );
      } on SocketException catch (e) {
        // 98: EADDRINUSE; -1: Dart's own answer when the holder is in this process
        final int? code = e.osError?.errorCode;
        if (code == 98 || code == -1) throw JournalInUseException(path);
      }
    }
    final RandomAccessFile file = await File('$path/journal.lock')
        .open(mode: FileMode.append);
    try {
      await file.lock();
    } on FileSystemException {
      await file.close();
      throw JournalInUseException(path);
    }
    return JournalLock._(null, file);
  }

  /// At most 107 bytes: the end of the path (readable in `/proc/net/unix`) and a checksum of all of it.
  static String _name(String path) {
    final String safe = path.replaceAll(RegExp('[^A-Za-z0-9.]'), '-');
    final String end = safe.length > 70
        ? safe.substring(safe.length - 70)
        : safe;
    return '@courier-journal-${crc32(utf8.encode(path)).toRadixString(16)}-$end';
  }

  Future<void> release() async {
    await _socket?.close();
    await _file?.close();
  }
}
