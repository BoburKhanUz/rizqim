// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'events9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Events9 _$Events9FromJson(Map<String, dynamic> json) => Events9(
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$Events9ToJson(Events9 instance) => <String, dynamic>{
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
