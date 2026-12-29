// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data423.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data423 _$Data423FromJson(Map<String, dynamic> json) => Data423(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data423ToJson(Data423 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
