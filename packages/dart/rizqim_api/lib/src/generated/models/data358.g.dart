// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data358.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data358 _$Data358FromJson(Map<String, dynamic> json) => Data358(
  event: Event.fromJson(json['event'] as Map<String, dynamic>),
  summary: Summary11.fromJson(json['summary'] as Map<String, dynamic>),
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows11.fromJson(e as Map<String, dynamic>))
      .toList(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries6.fromJson(e as Map<String, dynamic>))
      .toList(),
  cancellation: json['cancellation'] == null
      ? null
      : Cancellation.fromJson(json['cancellation'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data358ToJson(Data358 instance) => <String, dynamic>{
  'event': instance.event,
  'summary': instance.summary,
  'rows': instance.rows,
  'entries': instance.entries,
  'cancellation': instance.cancellation,
};
