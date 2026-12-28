// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_op_type.dart';
import 'payload.dart';

part 'ops.g.dart';

@JsonSerializable()
class Ops {
  const Ops({
    required this.opId,
    required this.seq,
    required this.type,
    required this.deliveryUuid,
    required this.occurredAt,
    required this.offline,
    required this.payload,
  });

  factory Ops.fromJson(Map<String, Object?> json) => _$OpsFromJson(json);

  /// A UUIDv7 the app made when the courier pressed; the same one on every retry.
  @JsonKey(name: 'op_id')
  final String opId;

  /// The app's own counter of ops, growing: never the same twice.
  final int seq;
  final CourierOpType type;
  @JsonKey(name: 'delivery_uuid')
  final String deliveryUuid;

  /// When the courier pressed, by the phone's clock.
  @JsonKey(name: 'occurred_at')
  final DateTime occurredAt;

  /// true: the op was queued without a connection.
  final bool offline;
  final Payload payload;

  Map<String, Object?> toJson() => _$OpsToJson(this);
}
