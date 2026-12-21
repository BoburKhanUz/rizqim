// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data256.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data256 _$Data256FromJson(Map<String, dynamic> json) => Data256(
  event: Event5.fromJson(json['event'] as Map<String, dynamic>),
  summary: Summary9.fromJson(json['summary'] as Map<String, dynamic>),
  rows: (json['rows'] as List<dynamic>)
      .map((e) => Rows10.fromJson(e as Map<String, dynamic>))
      .toList(),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries6.fromJson(e as Map<String, dynamic>))
      .toList(),
  cancellation: json['cancellation'] == null
      ? null
      : Cancellation3.fromJson(json['cancellation'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data256ToJson(Data256 instance) => <String, dynamic>{
  'event': instance.event,
  'summary': instance.summary,
  'rows': instance.rows,
  'entries': instance.entries,
  'cancellation': instance.cancellation,
};
