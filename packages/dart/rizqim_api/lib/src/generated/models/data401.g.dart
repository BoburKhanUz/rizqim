// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data401.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data401 _$Data401FromJson(Map<String, dynamic> json) => Data401(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data401ToJson(Data401 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
