// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ops.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Ops _$OpsFromJson(Map<String, dynamic> json) => Ops(
  opId: json['op_id'] as String,
  seq: (json['seq'] as num).toInt(),
  type: CourierOpType.fromJson(json['type'] as String),
  deliveryUuid: json['delivery_uuid'] as String,
  occurredAt: DateTime.parse(json['occurred_at'] as String),
  offline: json['offline'] as bool,
  payload: Payload.fromJson(json['payload'] as Map<String, dynamic>),
);

Map<String, dynamic> _$OpsToJson(Ops instance) => <String, dynamic>{
  'op_id': instance.opId,
  'seq': instance.seq,
  'type': instance.type,
  'delivery_uuid': instance.deliveryUuid,
  'occurred_at': instance.occurredAt.toIso8601String(),
  'offline': instance.offline,
  'payload': instance.payload,
};
