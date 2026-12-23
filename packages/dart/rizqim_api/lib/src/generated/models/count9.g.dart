// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'count9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Count9 _$Count9FromJson(Map<String, dynamic> json) => Count9(
  uuid: json['uuid'] as String,
  branchId: (json['branch_id'] as num).toInt(),
  branchName: json['branch_name'] as String?,
  status: json['status'] as String,
  statusLabel: json['status_label'] as String,
  note: json['note'] as String?,
  linesCount: (json['lines_count'] as num).toInt(),
  createdAt: json['created_at'] as String,
  createdBy: json['created_by'] == null
      ? null
      : CreatedBy10.fromJson(json['created_by'] as Map<String, dynamic>),
  submittedAt: json['submitted_at'] as String?,
  submittedBy: json['submitted_by'] == null
      ? null
      : SubmittedBy10.fromJson(json['submitted_by'] as Map<String, dynamic>),
  countedAt: json['counted_at'] as String?,
  postedAt: json['posted_at'] as String?,
  postedBy: json['posted_by'] == null
      ? null
      : PostedBy10.fromJson(json['posted_by'] as Map<String, dynamic>),
  cancelledAt: json['cancelled_at'] as String?,
  cancelledBy: json['cancelled_by'] == null
      ? null
      : CancelledBy10.fromJson(json['cancelled_by'] as Map<String, dynamic>),
  cancelReason: json['cancel_reason'] as String?,
  reopenReason: json['reopen_reason'] as String?,
  differingLines: (json['differing_lines'] as num?)?.toInt(),
);

Map<String, dynamic> _$Count9ToJson(Count9 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'branch_id': instance.branchId,
  'branch_name': instance.branchName,
  'status': instance.status,
  'status_label': instance.statusLabel,
  'note': instance.note,
  'lines_count': instance.linesCount,
  'created_at': instance.createdAt,
  'created_by': instance.createdBy,
  'submitted_at': instance.submittedAt,
  'submitted_by': instance.submittedBy,
  'counted_at': instance.countedAt,
  'posted_at': instance.postedAt,
  'posted_by': instance.postedBy,
  'cancelled_at': instance.cancelledAt,
  'cancelled_by': instance.cancelledBy,
  'cancel_reason': instance.cancelReason,
  'reopen_reason': instance.reopenReason,
  'differing_lines': instance.differingLines,
};
