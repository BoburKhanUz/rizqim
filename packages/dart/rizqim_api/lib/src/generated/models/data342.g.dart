// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data342.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data342 _$Data342FromJson(Map<String, dynamic> json) => Data342(
  event: Event2.fromJson(json['event'] as Map<String, dynamic>),
  settlement: Settlement2.fromJson(json['settlement'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data342ToJson(Data342 instance) => <String, dynamic>{
  'event': instance.event,
  'settlement': instance.settlement,
};
