// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data363.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data363 _$Data363FromJson(Map<String, dynamic> json) => Data363(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data363ToJson(Data363 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
