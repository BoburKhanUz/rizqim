// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data434.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data434 _$Data434FromJson(Map<String, dynamic> json) => Data434(
  channel: json['channel'] as String,
  lastRemindedAt: json['last_reminded_at'] as String,
  nextAllowedAt: json['next_allowed_at'] as String,
);

Map<String, dynamic> _$Data434ToJson(Data434 instance) => <String, dynamic>{
  'channel': instance.channel,
  'last_reminded_at': instance.lastRemindedAt,
  'next_allowed_at': instance.nextAllowedAt,
};
