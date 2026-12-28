// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order_alert_kind.dart';
import 'order_alert_state.dart';
import 'order_type.dart';

part 'alerts5.g.dart';

@JsonSerializable()
class Alerts5 {
  const Alerts5({
    required this.id,
    required this.orderUuid,
    required this.shortCode,
    required this.storeId,
    required this.branchId,
    required this.kind,
    required this.state,
    required this.startedAt,
    required this.phoneRingAt,
    required this.ringUntil,
    required this.tier,
    required this.ring,
    required this.type,
    required this.paid,
    required this.version,
  });

  factory Alerts5.fromJson(Map<String, Object?> json) =>
      _$Alerts5FromJson(json);

  final int id;
  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  @JsonKey(name: 'short_code')
  final String shortCode;
  @JsonKey(name: 'store_id')
  final int storeId;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final OrderAlertKind kind;
  final OrderAlertState state;
  @JsonKey(name: 'started_at')
  final String startedAt;
  @JsonKey(name: 'phone_ring_at')
  final String phoneRingAt;
  @JsonKey(name: 'ring_until')
  final String ringUntil;
  final int tier;
  final bool ring;
  final OrderType type;
  final bool paid;
  final int version;

  Map<String, Object?> toJson() => _$Alerts5ToJson(this);
}
