// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data507.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data507 _$Data507FromJson(Map<String, dynamic> json) => Data507(
  shift: json['shift'] == null
      ? null
      : Shift9.fromJson(json['shift'] as Map<String, dynamic>),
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

Map<String, dynamic> _$Data507ToJson(Data507 instance) => <String, dynamic>{
  'shift': instance.shift,
  'report': instance.report,
  'shifts': instance.shifts,
  'last_close': instance.lastClose,
};
