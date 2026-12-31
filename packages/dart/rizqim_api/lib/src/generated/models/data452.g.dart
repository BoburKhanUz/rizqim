// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data452.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data452 _$Data452FromJson(Map<String, dynamic> json) => Data452(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data452ToJson(Data452 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
