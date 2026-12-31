// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data445.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data445 _$Data445FromJson(Map<String, dynamic> json) => Data445(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data445ToJson(Data445 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
