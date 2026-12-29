// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data354.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data354 _$Data354FromJson(Map<String, dynamic> json) => Data354(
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

Map<String, dynamic> _$Data354ToJson(Data354 instance) => <String, dynamic>{
  'event': instance.event,
  'summary': instance.summary,
  'rows': instance.rows,
  'entries': instance.entries,
  'cancellation': instance.cancellation,
};
