// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data138.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data138 _$Data138FromJson(Map<String, dynamic> json) => Data138(
  changed: (json['changed'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  unchanged: (json['unchanged'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Data138ToJson(Data138 instance) => <String, dynamic>{
  'changed': instance.changed,
  'unchanged': instance.unchanged,
};
