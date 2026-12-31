// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data415.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data415 _$Data415FromJson(Map<String, dynamic> json) => Data415(
  channel: Channel.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data415ToJson(Data415 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
