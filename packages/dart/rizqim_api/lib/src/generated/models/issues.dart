// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_op_type.dart';
import 'courier_issue_reason.dart';
import 'courier4.dart';
import 'courier_issue_decision.dart';
import 'resolved_by.dart';

part 'issues.g.dart';

@JsonSerializable()
class Issues {
  const Issues({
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

  factory Issues.fromJson(Map<String, Object?> json) => _$IssuesFromJson(json);

  final String uuid;
  final CourierOpType type;
  final CourierIssueReason reason;
  @JsonKey(name: 'created_at')
  final String createdAt;
  final Courier4 courier;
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
  final ResolvedBy? resolvedBy;
  final String? note;

  Map<String, Object?> toJson() => _$IssuesToJson(this);
}
