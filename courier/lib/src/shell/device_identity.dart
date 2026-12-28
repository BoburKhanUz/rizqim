import 'package:rizqim_api/rizqim_api.dart';

/// This installation as the server knows it. The server gives a device its uuid at the first sign-in; sent back at
/// the next one, the same phone stays one device in the store's list instead of a new one each time. The token
/// storage forgets the uuid with the token, so it is kept here, over a sign-out.
///
/// The [type] and the storage [key] are the app's own and come from outside.
class DeviceIdentity {
  const DeviceIdentity({
    required this.type,
    required this.key,
    required this._memory,
    this.platform,
    this.appVersion,
  });

  /// `device.type` of the sign-in.
  final String type;
  final String key;
  final String? platform;
  final String? appVersion;
  final SecureKeyValueStore _memory;

  /// What a sign-in sends.
  Future<PhoneLoginDevice> forSignIn() async {
    String? uuid;
    try {
      uuid = await _memory.read(key);
    } on Object {
      // not readable: the server registers the phone as a new device
    }
    return PhoneLoginDevice(
      type: type,
      uuid: uuid,
      platform: platform,
      appVersion: appVersion,
    );
  }

  Future<void> keep(String uuid) async {
    try {
      await _memory.write(key, uuid);
    } on Object {
      // as above
    }
  }
}
