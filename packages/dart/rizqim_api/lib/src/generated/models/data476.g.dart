// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data476.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data476 _$Data476FromJson(Map<String, dynamic> json) => Data476(
  shift: json['shift'] == null
      ? null
      : Shift6.fromJson(json['shift'] as Map<String, dynamic>),
  report: json['report'] == null
      ? null
      : Report.fromJson(json['report'] as Map<String, dynamic>),
  shifts: (json['shifts'] as List<dynamic>)
      .map((e) => Shifts5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data476ToJson(Data476 instance) => <String, dynamic>{
  'shift': instance.shift,
  'report': instance.report,
  'shifts': instance.shifts,
};
