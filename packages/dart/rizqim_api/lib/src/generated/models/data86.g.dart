// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data86.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data86 _$Data86FromJson(Map<String, dynamic> json) => Data86(
  changed: (json['changed'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  unchanged: (json['unchanged'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Data86ToJson(Data86 instance) => <String, dynamic>{
  'changed': instance.changed,
  'unchanged': instance.unchanged,
};
