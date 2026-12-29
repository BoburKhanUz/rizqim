// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data490.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data490 _$Data490FromJson(Map<String, dynamic> json) => Data490(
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

Map<String, dynamic> _$Data490ToJson(Data490 instance) => <String, dynamic>{
  'shift': instance.shift,
  'report': instance.report,
  'shifts': instance.shifts,
  'last_close': instance.lastClose,
};
