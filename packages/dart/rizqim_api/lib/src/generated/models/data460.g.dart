// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data460.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data460 _$Data460FromJson(Map<String, dynamic> json) => Data460(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data460ToJson(Data460 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
