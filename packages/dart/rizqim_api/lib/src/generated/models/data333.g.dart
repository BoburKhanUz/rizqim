// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data333.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data333 _$Data333FromJson(Map<String, dynamic> json) => Data333(
  channel: Channel4.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data333ToJson(Data333 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
