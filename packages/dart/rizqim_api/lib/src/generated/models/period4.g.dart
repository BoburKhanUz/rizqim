// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'period4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Period4 _$Period4FromJson(Map<String, dynamic> json) => Period4(
  from: json['from'] as String,
  to: json['to'] as String,
  days: (json['days'] as num).toInt(),
  timezone: json['timezone'] as String,
  basis: json['basis'] as String,
);

Map<String, dynamic> _$Period4ToJson(Period4 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'days': instance.days,
  'timezone': instance.timezone,
  'basis': instance.basis,
};
