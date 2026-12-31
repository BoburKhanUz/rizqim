// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data387.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data387 _$Data387FromJson(Map<String, dynamic> json) => Data387(
  schedule: Schedule2.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry2.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal22.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data387ToJson(Data387 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
