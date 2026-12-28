// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data414.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data414 _$Data414FromJson(Map<String, dynamic> json) => Data414(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data414ToJson(Data414 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
