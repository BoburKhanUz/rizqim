// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data260.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data260 _$Data260FromJson(Map<String, dynamic> json) => Data260(
  event: Event2.fromJson(json['event'] as Map<String, dynamic>),
  settlement: Settlement2.fromJson(json['settlement'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data260ToJson(Data260 instance) => <String, dynamic>{
  'event': instance.event,
  'settlement': instance.settlement,
};
