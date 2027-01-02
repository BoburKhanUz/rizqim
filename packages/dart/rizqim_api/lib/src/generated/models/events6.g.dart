// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'events6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Events6 _$Events6FromJson(Map<String, dynamic> json) => Events6(
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$Events6ToJson(Events6 instance) => <String, dynamic>{
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
