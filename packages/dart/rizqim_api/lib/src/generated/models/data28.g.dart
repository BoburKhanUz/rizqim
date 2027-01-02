// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data28 _$Data28FromJson(Map<String, dynamic> json) => Data28(
  code: json['code'] as String?,
  channel: json['channel'] == null
      ? null
      : Channel.fromJson(json['channel'] as String),
  botUrl: json['bot_url'] as String?,
);

Map<String, dynamic> _$Data28ToJson(Data28 instance) => <String, dynamic>{
  'code': instance.code,
  'channel': instance.channel,
  'bot_url': instance.botUrl,
};
