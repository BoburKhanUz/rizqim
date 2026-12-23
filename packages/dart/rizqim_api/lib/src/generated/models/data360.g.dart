// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data360.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data360 _$Data360FromJson(Map<String, dynamic> json) => Data360(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data360ToJson(Data360 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
