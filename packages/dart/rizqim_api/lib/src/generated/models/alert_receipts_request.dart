// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items100.dart';

part 'alert_receipts_request.g.dart';

/// POST /staff/alerts/receipts (docs/PHASE8_PLAN.md 4.7): what a phone got since it last reported. No Idempotency-Key:.
/// a receipt is of one ring of one phone, and the same one again changes nothing.
@JsonSerializable()
class AlertReceiptsRequest {
  const AlertReceiptsRequest({
    required this.deviceUuid,
    required this.channelEnabled,
    required this.items,
  });

  factory AlertReceiptsRequest.fromJson(Map<String, Object?> json) =>
      _$AlertReceiptsRequestFromJson(json);

  /// The caller's own phone.
  @JsonKey(name: 'device_uuid')
  final String deviceUuid;

  /// false: the alarm cannot ring (notifications or the alarm's channel off, lowered or without a sound).
  @JsonKey(name: 'channel_enabled')
  final bool channelEnabled;

  /// At most 50; empty: only `channel_enabled` is reported and the server's time asked for.
  final List<Items100> items;

  Map<String, Object?> toJson() => _$AlertReceiptsRequestToJson(this);
}
