// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'alarm.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Alarm _$AlarmFromJson(Map<String, dynamic> json) => Alarm(
  answeredCount: (json['answered_count'] as num).toInt(),
  missedCount: (json['missed_count'] as num).toInt(),
  medianSeconds: (json['median_seconds'] as num?)?.toInt(),
);

Map<String, dynamic> _$AlarmToJson(Alarm instance) => <String, dynamic>{
  'answered_count': instance.answeredCount,
  'missed_count': instance.missedCount,
  'median_seconds': instance.medianSeconds,
};
