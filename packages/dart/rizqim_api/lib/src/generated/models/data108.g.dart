// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data108.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data108 _$Data108FromJson(Map<String, dynamic> json) => Data108(
  changed: (json['changed'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  unchanged: (json['unchanged'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Data108ToJson(Data108 instance) => <String, dynamic>{
  'changed': instance.changed,
  'unchanged': instance.unchanged,
};
