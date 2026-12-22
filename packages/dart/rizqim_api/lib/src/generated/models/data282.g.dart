// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data282.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data282 _$Data282FromJson(Map<String, dynamic> json) => Data282(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data282ToJson(Data282 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
