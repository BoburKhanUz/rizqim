// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'shifts8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Shifts8 _$Shifts8FromJson(Map<String, dynamic> json) => Shifts8(
  uuid: json['uuid'] as String,
  zNumber: (json['z_number'] as num?)?.toInt(),
  status: json['status'] as String,
);

Map<String, dynamic> _$Shifts8ToJson(Shifts8 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'z_number': instance.zNumber,
  'status': instance.status,
};
