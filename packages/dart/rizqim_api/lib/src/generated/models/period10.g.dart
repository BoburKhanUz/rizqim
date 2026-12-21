// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'period10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Period10 _$Period10FromJson(Map<String, dynamic> json) => Period10(
  from: json['from'] as String,
  to: json['to'] as String,
  days: (json['days'] as num).toInt(),
  timezone: json['timezone'] as String,
  basis: json['basis'] as String,
);

Map<String, dynamic> _$Period10ToJson(Period10 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'days': instance.days,
  'timezone': instance.timezone,
  'basis': instance.basis,
};
