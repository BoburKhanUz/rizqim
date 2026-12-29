// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data122.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data122 _$Data122FromJson(Map<String, dynamic> json) => Data122(
  changed: (json['changed'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  unchanged: (json['unchanged'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Data122ToJson(Data122 instance) => <String, dynamic>{
  'changed': instance.changed,
  'unchanged': instance.unchanged,
};
