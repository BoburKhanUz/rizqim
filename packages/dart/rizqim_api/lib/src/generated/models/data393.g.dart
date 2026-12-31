// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data393.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data393 _$Data393FromJson(Map<String, dynamic> json) => Data393(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data393ToJson(Data393 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
