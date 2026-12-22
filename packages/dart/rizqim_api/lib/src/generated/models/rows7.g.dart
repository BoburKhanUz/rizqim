// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows7 _$Rows7FromJson(Map<String, dynamic> json) => Rows7(
  weekday: (json['weekday'] as num).toInt(),
  hours: (json['hours'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Rows7ToJson(Rows7 instance) => <String, dynamic>{
  'weekday': instance.weekday,
  'hours': instance.hours,
};
