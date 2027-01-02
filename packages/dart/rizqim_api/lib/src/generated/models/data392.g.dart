// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data392.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data392 _$Data392FromJson(Map<String, dynamic> json) => Data392(
  id: (json['id'] as num).toInt(),
  branchId: (json['branch_id'] as num).toInt(),
  type: StopListSubject.fromJson(json['type'] as String),
  subjectId: (json['subject_id'] as num).toInt(),
  subjectUuid: json['subject_uuid'] as String?,
  name: json['name'] as String?,
  reason: json['reason'] as String?,
  until: json['until'] as String?,
  createdBy: (json['created_by'] as num?)?.toInt(),
  createdByName: json['created_by_name'] as String?,
  createdAt: json['created_at'] as String?,
  closes: json['closes'] == null
      ? null
      : Closes2.fromJson(json['closes'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data392ToJson(Data392 instance) => <String, dynamic>{
  'id': instance.id,
  'branch_id': instance.branchId,
  'type': instance.type,
  'subject_id': instance.subjectId,
  'subject_uuid': instance.subjectUuid,
  'name': instance.name,
  'reason': instance.reason,
  'until': instance.until,
  'created_by': instance.createdBy,
  'created_by_name': instance.createdByName,
  'created_at': instance.createdAt,
  'closes': instance.closes,
};
