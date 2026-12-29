// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data391.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data391 _$Data391FromJson(Map<String, dynamic> json) => Data391(
  channel: Channel4.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data391ToJson(Data391 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
