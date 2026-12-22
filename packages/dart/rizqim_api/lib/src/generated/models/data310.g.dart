// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data310.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data310 _$Data310FromJson(Map<String, dynamic> json) => Data310(
  channel: Channel4.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data310ToJson(Data310 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
