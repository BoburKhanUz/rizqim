// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_op_type.dart';
import 'courier_issue_reason.dart';
import 'courier7.dart';
import 'courier_issue_decision.dart';
import 'resolved_by2.dart';

part 'data75.g.dart';

@JsonSerializable()
class Data75 {
  const Data75({
    required this.uuid,
    required this.type,
    required this.reason,
    required this.createdAt,
    required this.courier,
    required this.deliveryUuid,
    required this.orderUuid,
    required this.orderCode,
    required this.decisions,
    required this.resolvedAt,
    required this.decision,
    required this.resolvedBy,
    required this.note,
  });

  factory Data75.fromJson(Map<String, Object?> json) => _$Data75FromJson(json);

  final String uuid;
  final CourierOpType type;
  final CourierIssueReason reason;
  @JsonKey(name: 'created_at')
  final String createdAt;
  final Courier7 courier;
  @JsonKey(name: 'delivery_uuid')
  final String? deliveryUuid;
  @JsonKey(name: 'order_uuid')
  final String? orderUuid;
  @JsonKey(name: 'order_code')
  final String? orderCode;
  final List<CourierIssueDecision> decisions;
  @JsonKey(name: 'resolved_at')
  final String? resolvedAt;
  final CourierIssueDecision? decision;
  @JsonKey(name: 'resolved_by')
  final ResolvedBy2? resolvedBy;
  final String? note;

  Map<String, Object?> toJson() => _$Data75ToJson(this);
}
