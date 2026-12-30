// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data435.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data435 _$Data435FromJson(Map<String, dynamic> json) => Data435(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data435ToJson(Data435 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
