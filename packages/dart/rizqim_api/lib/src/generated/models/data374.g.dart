// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data374.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data374 _$Data374FromJson(Map<String, dynamic> json) => Data374(
  event: Event5.fromJson(json['event'] as Map<String, dynamic>),
  summary: Summary13.fromJson(json['summary'] as Map<String, dynamic>),
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows14.fromJson(e as Map<String, dynamic>))
      .toList(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries8.fromJson(e as Map<String, dynamic>))
      .toList(),
  cancellation: json['cancellation'] == null
      ? null
      : Cancellation3.fromJson(json['cancellation'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data374ToJson(Data374 instance) => <String, dynamic>{
  'event': instance.event,
  'summary': instance.summary,
  'rows': instance.rows,
  'entries': instance.entries,
  'cancellation': instance.cancellation,
};
