// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data310.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data310 _$Data310FromJson(Map<String, dynamic> json) => Data310(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data310ToJson(Data310 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
