// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff42.dart';
import 'device26.dart';
import 'origin_device2.dart';
import 'order18.dart';
import 'unallocated_payments2.dart';
import 'resolved_by4.dart';

part 'data551.g.dart';

@JsonSerializable()
class Data551 {
  const Data551({
    required this.opId,
    required this.seq,
    required this.type,
    required this.typeLabel,
    required this.status,
    required this.reason,
    required this.message,
    required this.sigStatus,
    required this.staffContinued,
    required this.staff,
    required this.device,
    required this.originDevice,
    required this.occurredAt,
    required this.receivedAt,
    required this.appliedAt,
    required this.clockSkewSeconds,
    required this.order,
    required this.payload,
    required this.refs,
    required this.unallocatedPayments,
    required this.resolvedAt,
    required this.resolvedBy,
    required this.resolution,
    required this.resolutionNote,
  });

  factory Data551.fromJson(Map<String, Object?> json) =>
      _$Data551FromJson(json);

  @JsonKey(name: 'op_id')
  final String opId;
  final int seq;
  final String type;
  @JsonKey(name: 'type_label')
  final String typeLabel;
  final String status;
  final String? reason;
  final String? message;
  @JsonKey(name: 'sig_status')
  final String? sigStatus;
  @JsonKey(name: 'staff_continued')
  final bool staffContinued;
  final Staff42? staff;
  final Device26? device;
  @JsonKey(name: 'origin_device')
  final OriginDevice2? originDevice;
  @JsonKey(name: 'occurred_at')
  final String? occurredAt;
  @JsonKey(name: 'received_at')
  final String? receivedAt;
  @JsonKey(name: 'applied_at')
  final String? appliedAt;
  @JsonKey(name: 'clock_skew_seconds')
  final int? clockSkewSeconds;
  final Order18? order;
  final Map<String, dynamic> payload;
  final Map<String, dynamic> refs;
  @JsonKey(name: 'unallocated_payments')
  final List<UnallocatedPayments2> unallocatedPayments;
  @JsonKey(name: 'resolved_at')
  final String? resolvedAt;
  @JsonKey(name: 'resolved_by')
  final ResolvedBy4? resolvedBy;
  final String? resolution;
  @JsonKey(name: 'resolution_note')
  final String? resolutionNote;

  Map<String, Object?> toJson() => _$Data551ToJson(this);
}
