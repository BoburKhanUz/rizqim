// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data448.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data448 _$Data448FromJson(Map<String, dynamic> json) => Data448(
  channel: Channel.fromJson(json['channel'] as String),
  queued: json['queued'] as bool,
);

Map<String, dynamic> _$Data448ToJson(Data448 instance) => <String, dynamic>{
  'channel': instance.channel,
  'queued': instance.queued,
};
