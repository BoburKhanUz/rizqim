// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data424.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data424 _$Data424FromJson(Map<String, dynamic> json) => Data424(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data424ToJson(Data424 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
