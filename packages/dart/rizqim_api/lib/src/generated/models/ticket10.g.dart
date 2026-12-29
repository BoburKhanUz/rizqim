// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ticket10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ticket10 _$Ticket10FromJson(Map<String, dynamic> json) => Ticket10(
  requestId: json['request_id'] as String,
  kind: KitchenTicketKind.fromJson(json['kind'] as String),
  stationId: (json['station_id'] as num?)?.toInt(),
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
  targetName: json['target_name'] as String?,
  takenDevice: json['taken_device'] as String?,
  takenName: json['taken_name'] as String?,
  sourceKey: json['source_key'] as String?,
  requestedAt: json['requested_at'] as String,
  note: json['note'] as String?,
  orderLabel: json['order_label'] as String?,
  orderNote: json['order_note'] as String?,
  itemIds: (json['item_ids'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  order: Order12.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Ticket10ToJson(Ticket10 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'kind': instance.kind,
  'station_id': instance.stationId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
  'target_name': instance.targetName,
  'taken_device': instance.takenDevice,
  'taken_name': instance.takenName,
  'source_key': instance.sourceKey,
  'requested_at': instance.requestedAt,
  'note': instance.note,
  'order_label': instance.orderLabel,
  'order_note': instance.orderNote,
  'item_ids': instance.itemIds,
  'order': instance.order,
};
