// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data427.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data427 _$Data427FromJson(Map<String, dynamic> json) => Data427(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data427ToJson(Data427 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
