// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data414.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data414 _$Data414FromJson(Map<String, dynamic> json) => Data414(
  channel: Channel4.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data414ToJson(Data414 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
