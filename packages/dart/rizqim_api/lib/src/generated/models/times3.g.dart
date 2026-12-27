// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'times3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Times3 _$Times3FromJson(Map<String, dynamic> json) => Times3(
  assignedAt: json['assigned_at'] as String?,
  acceptedAt: json['accepted_at'] as String?,
  pickedUpAt: json['picked_up_at'] as String?,
  arrivedAt: json['arrived_at'] as String?,
  completedAt: json['completed_at'] as String?,
  returnedAt: json['returned_at'] as String?,
  endedAt: json['ended_at'] as String?,
);

Map<String, dynamic> _$Times3ToJson(Times3 instance) => <String, dynamic>{
  'assigned_at': instance.assignedAt,
  'accepted_at': instance.acceptedAt,
  'picked_up_at': instance.pickedUpAt,
  'arrived_at': instance.arrivedAt,
  'completed_at': instance.completedAt,
  'returned_at': instance.returnedAt,
  'ended_at': instance.endedAt,
};
