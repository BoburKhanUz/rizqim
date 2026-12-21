// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data254.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data254 _$Data254FromJson(Map<String, dynamic> json) => Data254(
  event: Event2.fromJson(json['event'] as Map<String, dynamic>),
  settlement: Settlement2.fromJson(json['settlement'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data254ToJson(Data254 instance) => <String, dynamic>{
  'event': instance.event,
  'settlement': instance.settlement,
};
