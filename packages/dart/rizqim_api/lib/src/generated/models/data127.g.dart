// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data127.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data127 _$Data127FromJson(Map<String, dynamic> json) => Data127(
  changed: (json['changed'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  unchanged: (json['unchanged'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Data127ToJson(Data127 instance) => <String, dynamic>{
  'changed': instance.changed,
  'unchanged': instance.unchanged,
};
