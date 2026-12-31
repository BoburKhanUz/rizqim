// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data386.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data386 _$Data386FromJson(Map<String, dynamic> json) => Data386(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data386ToJson(Data386 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
