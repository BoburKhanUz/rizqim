// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'done_today.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DoneToday _$DoneTodayFromJson(Map<String, dynamic> json) => DoneToday(
  uuid: json['uuid'] as String,
  name: json['name'] as String,
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$DoneTodayToJson(DoneToday instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'name': instance.name,
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
