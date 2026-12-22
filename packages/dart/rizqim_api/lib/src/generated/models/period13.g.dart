// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'period13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Period13 _$Period13FromJson(Map<String, dynamic> json) => Period13(
  from: json['from'] as String,
  to: json['to'] as String,
  days: (json['days'] as num).toInt(),
  timezone: json['timezone'] as String,
  basis: json['basis'] as String,
);

Map<String, dynamic> _$Period13ToJson(Period13 instance) => <String, dynamic>{
  'from': instance.from,
  'to': instance.to,
  'days': instance.days,
  'timezone': instance.timezone,
  'basis': instance.basis,
};
