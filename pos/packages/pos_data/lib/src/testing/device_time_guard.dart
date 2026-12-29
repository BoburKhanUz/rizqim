import 'dart:io';

/// The files of an app's [lib] that take a time, or the start of a day, in the zone of the device: every clock on a POS
/// screen is the store's (`storeHm`, `toStoreTime()` and `toStoreDay()` of pos_core), whatever zone the tablet or the phone is
/// set to. Each app's tests expect none. (`formatTime`, `formatDate`, `toLocalDate` of rizqim_core: the device's zone.)
List<String> deviceTimeOffenders({String lib = 'lib'}) => <String>[
  for (final FileSystemEntity f in Directory(lib).listSync(recursive: true))
    if (f is File &&
        f.path.endsWith('.dart') &&
        f.readAsStringSync().contains(
          RegExp(
            r'\.toLocal\(\)|\b(formatTime|formatDate|formatDateTime|toLocalDate)\(|\bDateTime\(\s*\w+\.year',
          ),
        ))
      f.path,
];
