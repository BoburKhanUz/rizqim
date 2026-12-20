// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'previous_day.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PreviousDay _$PreviousDayFromJson(Map<String, dynamic> json) => PreviousDay(
  date: json['date'] as String,
  received: json['received'] as String,
  percent: (json['percent'] as num?)?.toInt(),
);

Map<String, dynamic> _$PreviousDayToJson(PreviousDay instance) =>
    <String, dynamic>{
      'date': instance.date,
      'received': instance.received,
      'percent': instance.percent,
    };
