// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'alarm11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Alarm11 _$Alarm11FromJson(Map<String, dynamic> json) => Alarm11(
  answeredCount: (json['answered_count'] as num).toInt(),
  missedCount: (json['missed_count'] as num).toInt(),
  medianSeconds: (json['median_seconds'] as num?)?.toInt(),
);

Map<String, dynamic> _$Alarm11ToJson(Alarm11 instance) => <String, dynamic>{
  'answered_count': instance.answeredCount,
  'missed_count': instance.missedCount,
  'median_seconds': instance.medianSeconds,
};
