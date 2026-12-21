// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'period2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Period2 _$Period2FromJson(Map<String, dynamic> json) => Period2(
  from: json['from'] as String,
  to: json['to'] as String,
  timezone: json['timezone'] as String,
  isOpen: json['is_open'] as bool,
  generatedAt: json['generated_at'] as String,
);

Map<String, dynamic> _$Period2ToJson(Period2 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'timezone': instance.timezone,
  'is_open': instance.isOpen,
  'generated_at': instance.generatedAt,
};
