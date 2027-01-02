// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data419.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data419 _$Data419FromJson(Map<String, dynamic> json) => Data419(
  schedule: Schedule.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry.fromJson(json['entry'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data419ToJson(Data419 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
};
