// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'period8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Period8 _$Period8FromJson(Map<String, dynamic> json) => Period8(
  from: json['from'] as String,
  to: json['to'] as String,
  days: (json['days'] as num).toInt(),
  timezone: json['timezone'] as String,
  basis: json['basis'] as String,
);

Map<String, dynamic> _$Period8ToJson(Period8 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'days': instance.days,
  'timezone': instance.timezone,
  'basis': instance.basis,
};
