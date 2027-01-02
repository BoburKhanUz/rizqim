// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'events7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Events7 _$Events7FromJson(Map<String, dynamic> json) => Events7(
  kind: AgentPlaceEventKind.fromJson(json['kind'] as String),
  label: json['label'] as String,
  at: json['at'] as String,
);

Map<String, dynamic> _$Events7ToJson(Events7 instance) => <String, dynamic>{
  'kind': instance.kind,
  'label': instance.label,
  'at': instance.at,
};
