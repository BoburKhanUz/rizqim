// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'events8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Events8 _$Events8FromJson(Map<String, dynamic> json) => Events8(
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$Events8ToJson(Events8 instance) => <String, dynamic>{
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
