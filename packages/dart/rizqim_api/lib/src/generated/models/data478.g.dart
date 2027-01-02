// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data478.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data478 _$Data478FromJson(Map<String, dynamic> json) => Data478(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data478ToJson(Data478 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
