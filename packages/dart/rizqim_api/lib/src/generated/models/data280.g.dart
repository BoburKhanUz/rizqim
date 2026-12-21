// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data280.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data280 _$Data280FromJson(Map<String, dynamic> json) => Data280(
  channel: Channel4.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data280ToJson(Data280 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
