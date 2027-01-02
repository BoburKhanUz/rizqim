// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'events4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Events4 _$Events4FromJson(Map<String, dynamic> json) => Events4(
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$Events4ToJson(Events4 instance) => <String, dynamic>{
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
