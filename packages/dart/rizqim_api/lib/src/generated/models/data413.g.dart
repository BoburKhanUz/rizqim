// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data413.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data413 _$Data413FromJson(Map<String, dynamic> json) => Data413(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data413ToJson(Data413 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
