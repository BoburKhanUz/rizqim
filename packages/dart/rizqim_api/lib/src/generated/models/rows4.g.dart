// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows4 _$Rows4FromJson(Map<String, dynamic> json) => Rows4(
  weekday: (json['weekday'] as num).toInt(),
  hours: (json['hours'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Rows4ToJson(Rows4 instance) => <String, dynamic>{
  'weekday': instance.weekday,
  'hours': instance.hours,
};
