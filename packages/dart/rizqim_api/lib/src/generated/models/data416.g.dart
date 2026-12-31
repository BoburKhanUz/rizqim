// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data416.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data416 _$Data416FromJson(Map<String, dynamic> json) => Data416(
  channel: Channel.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data416ToJson(Data416 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
