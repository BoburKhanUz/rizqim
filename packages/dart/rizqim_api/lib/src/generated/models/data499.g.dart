// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data499.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data499 _$Data499FromJson(Map<String, dynamic> json) => Data499(
  opId: json['op_id'] as String,
  seq: (json['seq'] as num).toInt(),
  type: json['type'] as String,
  typeLabel: json['type_label'] as String,
  status: json['status'] as String,
  reason: json['reason'] as String?,
  message: json['message'] as String?,
  sigStatus: json['sig_status'] as String?,
  staffContinued: json['staff_continued'] as bool,
  staff: json['staff'] == null
      ? null
      : Staff30.fromJson(json['staff'] as Map<String, dynamic>),
  device: json['device'] == null
      ? null
      : Device26.fromJson(json['device'] as Map<String, dynamic>),
  originDevice: json['origin_device'] == null
      ? null
      : OriginDevice2.fromJson(json['origin_device'] as Map<String, dynamic>),
  occurredAt: json['occurred_at'] as String?,
  receivedAt: json['received_at'] as String?,
  appliedAt: json['applied_at'] as String?,
  clockSkewSeconds: (json['clock_skew_seconds'] as num?)?.toInt(),
  order: json['order'] == null
      ? null
      : Order17.fromJson(json['order'] as Map<String, dynamic>),
  payload: json['payload'] as Map<String, dynamic>,
  refs: json['refs'] as Map<String, dynamic>,
  unallocatedPayments: (json['unallocated_payments'] as List<dynamic>)
      .map((e) => UnallocatedPayments2.fromJson(e as Map<String, dynamic>))
      .toList(),
  resolvedAt: json['resolved_at'] as String?,
  resolvedBy: json['resolved_by'] == null
      ? null
      : ResolvedBy4.fromJson(json['resolved_by'] as Map<String, dynamic>),
  resolution: json['resolution'] as String?,
  resolutionNote: json['resolution_note'] as String?,
);

Map<String, dynamic> _$Data499ToJson(Data499 instance) => <String, dynamic>{
  'op_id': instance.opId,
  'seq': instance.seq,
  'type': instance.type,
  'type_label': instance.typeLabel,
  'status': instance.status,
  'reason': instance.reason,
  'message': instance.message,
  'sig_status': instance.sigStatus,
  'staff_continued': instance.staffContinued,
  'staff': instance.staff,
  'device': instance.device,
  'origin_device': instance.originDevice,
  'occurred_at': instance.occurredAt,
  'received_at': instance.receivedAt,
  'applied_at': instance.appliedAt,
  'clock_skew_seconds': instance.clockSkewSeconds,
  'order': instance.order,
  'payload': instance.payload,
  'refs': instance.refs,
  'unallocated_payments': instance.unallocatedPayments,
  'resolved_at': instance.resolvedAt,
  'resolved_by': instance.resolvedBy,
  'resolution': instance.resolution,
  'resolution_note': instance.resolutionNote,
};
