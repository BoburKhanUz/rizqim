// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'events3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Events3 _$Events3FromJson(Map<String, dynamic> json) => Events3(
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$Events3ToJson(Events3 instance) => <String, dynamic>{
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
