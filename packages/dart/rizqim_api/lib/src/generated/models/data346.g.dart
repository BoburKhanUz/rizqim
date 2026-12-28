// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data346.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data346 _$Data346FromJson(Map<String, dynamic> json) => Data346(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data346ToJson(Data346 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
