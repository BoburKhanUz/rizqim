// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'receipts.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Receipts _$ReceiptsFromJson(Map<String, dynamic> json) => Receipts(
  uuid: json['uuid'] as String,
  occurredAt: json['occurred_at'] as String,
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines27.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$ReceiptsToJson(Receipts instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'occurred_at': instance.occurredAt,
  'lines': instance.lines,
};
