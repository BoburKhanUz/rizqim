// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data369.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data369 _$Data369FromJson(Map<String, dynamic> json) => Data369(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data369ToJson(Data369 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
