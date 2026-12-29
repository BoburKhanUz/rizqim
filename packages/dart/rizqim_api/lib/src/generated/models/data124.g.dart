// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data124.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data124 _$Data124FromJson(Map<String, dynamic> json) => Data124(
  changed: (json['changed'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  unchanged: (json['unchanged'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Data124ToJson(Data124 instance) => <String, dynamic>{
  'changed': instance.changed,
  'unchanged': instance.unchanged,
};
