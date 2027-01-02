// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data10 _$Data10FromJson(Map<String, dynamic> json) => Data10(
  code: json['code'] as String?,
  channel: json['channel'] == null
      ? null
      : Channel.fromJson(json['channel'] as String),
  botUrl: json['bot_url'] as String?,
);

Map<String, dynamic> _$Data10ToJson(Data10 instance) => <String, dynamic>{
  'code': instance.code,
  'channel': instance.channel,
  'bot_url': instance.botUrl,
};
