// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data429.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data429 _$Data429FromJson(Map<String, dynamic> json) => Data429(
  channel: Channel.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data429ToJson(Data429 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
