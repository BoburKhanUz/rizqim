// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'shift4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Shift4 _$Shift4FromJson(Map<String, dynamic> json) => Shift4(
  uuid: json['uuid'] as String,
  state: CourierShiftState.fromJson(json['state'] as String),
  startedAt: json['started_at'] as String,
  endedAt: json['ended_at'] as String?,
  endReason: json['end_reason'] == null
      ? null
      : CourierShiftEndReason.fromJson(json['end_reason'] as String),
  needsReassign: json['needs_reassign'] as bool,
  thisDevice: json['this_device'] as bool,
);

Map<String, dynamic> _$Shift4ToJson(Shift4 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'state': instance.state,
  'started_at': instance.startedAt,
  'ended_at': instance.endedAt,
  'end_reason': instance.endReason,
  'needs_reassign': instance.needsReassign,
  'this_device': instance.thisDevice,
};
