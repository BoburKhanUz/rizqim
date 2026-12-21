// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data368.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data368 _$Data368FromJson(Map<String, dynamic> json) => Data368(
  shift: json['shift'] == null
      ? null
      : Shift2.fromJson(json['shift'] as Map<String, dynamic>),
  report: json['report'] == null
      ? null
      : Report.fromJson(json['report'] as Map<String, dynamic>),
  shifts: (json['shifts'] as List<dynamic>)
      .map((e) => Shifts5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data368ToJson(Data368 instance) => <String, dynamic>{
  'shift': instance.shift,
  'report': instance.report,
  'shifts': instance.shifts,
};
