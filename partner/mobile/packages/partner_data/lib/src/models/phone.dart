import 'json.dart';

/// An install the person is signed in on (`GET /devices`).
class PartnerPhone {
  const PartnerPhone({
    required this.uuid,
    required this.type,
    required this.name,
    required this.isThis,
    required this.hasPushToken,
    this.platform,
    this.appVersion,
    this.lastSeenAt,
  });

  factory PartnerPhone.fromJson(Json j, {String? mine}) {
    final String uuid = stringOf(j['uuid']) ?? '';
    return PartnerPhone(
      uuid: uuid,
      type: stringOf(j['type']) ?? '',
      name: stringOf(j['name']) ?? '',
      isThis: uuid.isNotEmpty && uuid == mine,
      hasPushToken: boolOf(j['has_push_token']),
      platform: stringOf(j['platform']),
      appVersion: stringOf(j['app_version']),
      lastSeenAt: timeOf(j['last_seen_at']),
    );
  }

  final String uuid;

  /// `partner_mobile`, `web`, ...
  final String type;
  final String name;

  /// The phone in the person's hand: signing out ends it, not removing it.
  final bool isThis;

  /// An alarm can be sent to it.
  final bool hasPushToken;
  final String? platform;
  final String? appVersion;
  final DateTime? lastSeenAt;
}
