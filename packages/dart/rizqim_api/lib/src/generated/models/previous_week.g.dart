// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'previous_week.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PreviousWeek _$PreviousWeekFromJson(Map<String, dynamic> json) => PreviousWeek(
  date: json['date'] as String,
  received: json['received'] as String,
  percent: (json['percent'] as num?)?.toInt(),
);

Map<String, dynamic> _$PreviousWeekToJson(PreviousWeek instance) =>
    <String, dynamic>{
      'date': instance.date,
      'received': instance.received,
      'percent': instance.percent,
    };
