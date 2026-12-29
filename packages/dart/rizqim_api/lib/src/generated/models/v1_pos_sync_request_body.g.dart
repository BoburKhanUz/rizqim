// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_pos_sync_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1PosSyncRequestBody _$V1PosSyncRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1PosSyncRequestBody(
  operations: (json['operations'] as List<dynamic>)
      .map((e) => Operations.fromJson(e as Map<String, dynamic>))
      .toList(),
  sentAt: json['sent_at'] == null
      ? null
      : DateTime.parse(json['sent_at'] as String),
  clockOffsetSeconds: (json['clock_offset_seconds'] as num?)?.toInt(),
  queue: json['queue'] == null
      ? null
      : Queue35.fromJson(json['queue'] as Map<String, dynamic>),
  printedTickets: (json['printed_tickets'] as List<dynamic>?)
      ?.map((e) => PrintedTickets.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$V1PosSyncRequestBodyToJson(
  V1PosSyncRequestBody instance,
) => <String, dynamic>{
  'sent_at': instance.sentAt?.toIso8601String(),
  'clock_offset_seconds': instance.clockOffsetSeconds,
  'queue': instance.queue,
  'printed_tickets': instance.printedTickets,
  'operations': instance.operations,
};
