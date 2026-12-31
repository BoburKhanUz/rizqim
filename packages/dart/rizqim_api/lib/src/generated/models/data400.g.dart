// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data400.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data400 _$Data400FromJson(Map<String, dynamic> json) => Data400(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data400ToJson(Data400 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
