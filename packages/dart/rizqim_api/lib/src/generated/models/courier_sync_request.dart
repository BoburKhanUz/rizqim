// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'ops.dart';

part 'courier_sync_request.g.dart';

/// POST /courier/sync (7.2): the batch of delivery actions a phone queued. A malformed batch is a 422 and none of its.
/// ops is applied. No Idempotency-Key: every op carries its own `op_id`.
///
/// `payload` by `type`: picked_up `{}`; arrived `{lat?, lng?, acc?, far?}`; delivered `{code?, cash_collected, lat?,.
/// lng?, acc?}`; failed `{reason, note?, call_attempts?, lat?, lng?}`; returned `{}`. A confirmation code is checked.
/// and forgotten: never stored, never logged. The body is at most 64 KB (nginx answers a larger one 413).
@JsonSerializable()
class CourierSyncRequest {
  const CourierSyncRequest({
    required this.deviceUuid,
    required this.sentAt,
    required this.ops,
  });

  factory CourierSyncRequest.fromJson(Map<String, Object?> json) =>
      _$CourierSyncRequestFromJson(json);

  /// This installation: the device of the caller's token (403 `device_invalid`), and, while a shift is open, the shift's (403 `device_mismatch`).
  @JsonKey(name: 'device_uuid')
  final String deviceUuid;

  /// The phone's clock when the batch left: the server shifts every `occurred_at` by the difference.
  @JsonKey(name: 'sent_at')
  final DateTime sentAt;

  /// In the order they happened; at most 50.
  final List<Ops> ops;

  Map<String, Object?> toJson() => _$CourierSyncRequestToJson(this);
}
