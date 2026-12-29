// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order_alert_state.dart';
import 'acked_by2.dart';
import 'order_alert_ack_via.dart';
import 'order_alert_ack_reason.dart';

part 'data521.g.dart';

@JsonSerializable()
class Data521 {
  const Data521({
    required this.id,
    required this.orderUuid,
    required this.state,
    required this.ackedAt,
    required this.ackedBy,
    required this.ackVia,
    required this.ackReason,
    required this.version,
  });

  factory Data521.fromJson(Map<String, Object?> json) =>
      _$Data521FromJson(json);

  final int id;
  @JsonKey(name: 'order_uuid')
  final String orderUuid;
  final OrderAlertState state;
  @JsonKey(name: 'acked_at')
  final String? ackedAt;
  @JsonKey(name: 'acked_by')
  final AckedBy2? ackedBy;
  @JsonKey(name: 'ack_via')
  final OrderAlertAckVia? ackVia;
  @JsonKey(name: 'ack_reason')
  final OrderAlertAckReason? ackReason;
  final int version;

  Map<String, Object?> toJson() => _$Data521ToJson(this);
}
