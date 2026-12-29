// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data474.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data474 _$Data474FromJson(Map<String, dynamic> json) => Data474(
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

Map<String, dynamic> _$Data474ToJson(Data474 instance) => <String, dynamic>{
  'shift': instance.shift,
  'report': instance.report,
  'shifts': instance.shifts,
};
