// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data301.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data301 _$Data301FromJson(Map<String, dynamic> json) => Data301(
  event: Event2.fromJson(json['event'] as Map<String, dynamic>),
  settlement: Settlement2.fromJson(json['settlement'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data301ToJson(Data301 instance) => <String, dynamic>{
  'event': instance.event,
  'settlement': instance.settlement,
};
