// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'created_by10.dart';
import 'submitted_by10.dart';
import 'posted_by10.dart';
import 'cancelled_by10.dart';

part 'count9.g.dart';

@JsonSerializable()
class Count9 {
  const Count9({
    required this.uuid,
    required this.branchId,
    required this.branchName,
    required this.status,
    required this.statusLabel,
    required this.note,
    required this.linesCount,
    required this.createdAt,
    required this.createdBy,
    required this.submittedAt,
    required this.submittedBy,
    required this.countedAt,
    required this.postedAt,
    required this.postedBy,
    required this.cancelledAt,
    required this.cancelledBy,
    required this.cancelReason,
    required this.reopenReason,
    this.differingLines,
  });

  factory Count9.fromJson(Map<String, Object?> json) => _$Count9FromJson(json);

  final String uuid;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'branch_name')
  final String? branchName;
  final String status;
  @JsonKey(name: 'status_label')
  final String statusLabel;
  final String? note;
  @JsonKey(name: 'lines_count')
  final int linesCount;
  @JsonKey(name: 'created_at')
  final String createdAt;
  @JsonKey(name: 'created_by')
  final CreatedBy10? createdBy;
  @JsonKey(name: 'submitted_at')
  final String? submittedAt;
  @JsonKey(name: 'submitted_by')
  final SubmittedBy10? submittedBy;
  @JsonKey(name: 'counted_at')
  final String? countedAt;
  @JsonKey(name: 'posted_at')
  final String? postedAt;
  @JsonKey(name: 'posted_by')
  final PostedBy10? postedBy;
  @JsonKey(name: 'cancelled_at')
  final String? cancelledAt;
  @JsonKey(name: 'cancelled_by')
  final CancelledBy10? cancelledBy;
  @JsonKey(name: 'cancel_reason')
  final String? cancelReason;
  @JsonKey(name: 'reopen_reason')
  final String? reopenReason;
  @JsonKey(name: 'differing_lines')
  final int? differingLines;

  Map<String, Object?> toJson() => _$Count9ToJson(this);
}
