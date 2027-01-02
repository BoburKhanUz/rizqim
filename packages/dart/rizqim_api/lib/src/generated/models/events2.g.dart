// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'events2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Events2 _$Events2FromJson(Map<String, dynamic> json) => Events2(
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$Events2ToJson(Events2 instance) => <String, dynamic>{
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
