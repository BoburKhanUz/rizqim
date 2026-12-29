// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data428.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data428 _$Data428FromJson(Map<String, dynamic> json) => Data428(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data428ToJson(Data428 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
