// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data364.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data364 _$Data364FromJson(Map<String, dynamic> json) => Data364(
  schedule: Schedule2.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry2.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal22.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data364ToJson(Data364 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
