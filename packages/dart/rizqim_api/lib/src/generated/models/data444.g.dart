// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data444.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data444 _$Data444FromJson(Map<String, dynamic> json) => Data444(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data444ToJson(Data444 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
