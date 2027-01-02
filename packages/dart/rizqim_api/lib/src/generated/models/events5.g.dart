// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'events5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Events5 _$Events5FromJson(Map<String, dynamic> json) => Events5(
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$Events5ToJson(Events5 instance) => <String, dynamic>{
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
