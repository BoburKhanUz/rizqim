// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'last_close.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

LastClose _$LastCloseFromJson(Map<String, dynamic> json) => LastClose(
  shiftUuid: json['shift_uuid'] as String,
  zNumber: (json['z_number'] as num?)?.toInt(),
  countedCash: json['counted_cash'] as String,
  closedAt: json['closed_at'] as String?,
  closedBy: json['closed_by'] == null
      ? null
      : ClosedBy8.fromJson(json['closed_by'] as Map<String, dynamic>),
);

Map<String, dynamic> _$LastCloseToJson(LastClose instance) => <String, dynamic>{
  'shift_uuid': instance.shiftUuid,
  'z_number': instance.zNumber,
  'counted_cash': instance.countedCash,
  'closed_at': instance.closedAt,
  'closed_by': instance.closedBy,
};
