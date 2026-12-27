// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'alerts5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Alerts5 _$Alerts5FromJson(Map<String, dynamic> json) => Alerts5(
  id: (json['id'] as num).toInt(),
  orderUuid: json['order_uuid'] as String,
  shortCode: json['short_code'] as String,
  storeId: (json['store_id'] as num).toInt(),
  branchId: (json['branch_id'] as num?)?.toInt(),
  kind: OrderAlertKind.fromJson(json['kind'] as String),
  state: OrderAlertState.fromJson(json['state'] as String),
  startedAt: json['started_at'] as String,
  phoneRingAt: json['phone_ring_at'] as String,
  ringUntil: json['ring_until'] as String,
  tier: (json['tier'] as num).toInt(),
  ring: json['ring'] as bool,
  type: OrderType.fromJson(json['type'] as String),
  paid: json['paid'] as bool,
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Alerts5ToJson(Alerts5 instance) => <String, dynamic>{
  'id': instance.id,
  'order_uuid': instance.orderUuid,
  'short_code': instance.shortCode,
  'store_id': instance.storeId,
  'branch_id': instance.branchId,
  'kind': instance.kind,
  'state': instance.state,
  'started_at': instance.startedAt,
  'phone_ring_at': instance.phoneRingAt,
  'ring_until': instance.ringUntil,
  'tier': instance.tier,
  'ring': instance.ring,
  'type': instance.type,
  'paid': instance.paid,
  'version': instance.version,
};
