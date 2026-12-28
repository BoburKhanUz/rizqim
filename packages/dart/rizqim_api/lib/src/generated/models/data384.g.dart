// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data384.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data384 _$Data384FromJson(Map<String, dynamic> json) => Data384(
  channel: Channel4.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data384ToJson(Data384 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
