// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data420.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data420 _$Data420FromJson(Map<String, dynamic> json) => Data420(
  schedule: Schedule2.fromJson(json['schedule'] as Map<String, dynamic>),
  entry: Entry2.fromJson(json['entry'] as Map<String, dynamic>),
  fiscal: Fiscal22.fromJson(json['fiscal'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data420ToJson(Data420 instance) => <String, dynamic>{
  'schedule': instance.schedule,
  'entry': instance.entry,
  'fiscal': instance.fiscal,
};
