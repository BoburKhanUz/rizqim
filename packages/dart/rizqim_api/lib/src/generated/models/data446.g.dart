// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data446.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data446 _$Data446FromJson(Map<String, dynamic> json) => Data446(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data446ToJson(Data446 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
