// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data422.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data422 _$Data422FromJson(Map<String, dynamic> json) => Data422(
  channel: Channel.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data422ToJson(Data422 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
