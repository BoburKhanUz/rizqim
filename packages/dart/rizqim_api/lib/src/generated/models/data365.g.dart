// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data365.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data365 _$Data365FromJson(Map<String, dynamic> json) => Data365(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data365ToJson(Data365 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
