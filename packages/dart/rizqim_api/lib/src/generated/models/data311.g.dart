// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data311.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data311 _$Data311FromJson(Map<String, dynamic> json) => Data311(
  schedule: Schedule2.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry2.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal22.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data311ToJson(Data311 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
