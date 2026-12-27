// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data340.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data340 _$Data340FromJson(Map<String, dynamic> json) => Data340(
  event: Event4.fromJson(json['event'] as Map<String, dynamic>),
  summary: Summary12.fromJson(json['summary'] as Map<String, dynamic>),
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows13.fromJson(e as Map<String, dynamic>))
      .toList(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries5.fromJson(e as Map<String, dynamic>))
      .toList(),
  cancellation: json['cancellation'] == null
      ? null
      : Cancellation2.fromJson(json['cancellation'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data340ToJson(Data340 instance) => <String, dynamic>{
  'event': instance.event,
  'summary': instance.summary,
  'rows': instance.rows,
  'entries': instance.entries,
  'cancellation': instance.cancellation,
};
