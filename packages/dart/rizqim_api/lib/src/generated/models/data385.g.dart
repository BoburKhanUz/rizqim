// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data385.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data385 _$Data385FromJson(Map<String, dynamic> json) => Data385(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data385ToJson(Data385 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
