// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data506.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data506 _$Data506FromJson(Map<String, dynamic> json) => Data506(
  id: (json['id'] as num).toInt(),
  orderUuid: json['order_uuid'] as String,
  state: OrderAlertState.fromJson(json['state'] as String),
  ackedAt: json['acked_at'] as String?,
  ackedBy: json['acked_by'] == null
      ? null
      : AckedBy2.fromJson(json['acked_by'] as Map<String, dynamic>),
  ackVia: json['ack_via'] == null
      ? null
      : OrderAlertAckVia.fromJson(json['ack_via'] as String),
  ackReason: json['ack_reason'] == null
      ? null
      : OrderAlertAckReason.fromJson(json['ack_reason'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data506ToJson(Data506 instance) => <String, dynamic>{
  'id': instance.id,
  'order_uuid': instance.orderUuid,
  'state': instance.state,
  'acked_at': instance.ackedAt,
  'acked_by': instance.ackedBy,
  'ack_via': instance.ackVia,
  'ack_reason': instance.ackReason,
  'version': instance.version,
};
