// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data322.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data322 _$Data322FromJson(Map<String, dynamic> json) => Data322(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data322ToJson(Data322 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
