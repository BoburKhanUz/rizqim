// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'writeoffs.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Writeoffs _$WriteoffsFromJson(Map<String, dynamic> json) => Writeoffs(
  uuid: json['uuid'] as String,
  occurredAt: json['occurred_at'] as String,
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines28.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$WriteoffsToJson(Writeoffs instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'occurred_at': instance.occurredAt,
  'lines': instance.lines,
};
