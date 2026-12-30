// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data401.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data401 _$Data401FromJson(Map<String, dynamic> json) => Data401(
  channel: Channel4.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data401ToJson(Data401 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
