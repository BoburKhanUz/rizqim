// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data494.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data494 _$Data494FromJson(Map<String, dynamic> json) => Data494(
  shift: json['shift'] == null
      ? null
      : Shift6.fromJson(json['shift'] as Map<String, dynamic>),
  report: json['report'] == null
      ? null
      : Report.fromJson(json['report'] as Map<String, dynamic>),
  shifts: (json['shifts'] as List<dynamic>)
      .map((e) => Shifts5.fromJson(e as Map<String, dynamic>))
      .toList(),
  lastClose: json['last_close'] == null
      ? null
      : LastClose.fromJson(json['last_close'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data494ToJson(Data494 instance) => <String, dynamic>{
  'shift': instance.shift,
  'report': instance.report,
  'shifts': instance.shifts,
  'last_close': instance.lastClose,
};
