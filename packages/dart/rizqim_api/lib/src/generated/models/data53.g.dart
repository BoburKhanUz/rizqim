// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data53.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data53 _$Data53FromJson(Map<String, dynamic> json) => Data53(
  uuid: json['uuid'] as String,
  type: CourierOpType.fromJson(json['type'] as String),
  reason: CourierIssueReason.fromJson(json['reason'] as String),
  createdAt: json['created_at'] as String,
  courier: Courier6.fromJson(json['courier'] as Map<String, dynamic>),
  deliveryUuid: json['delivery_uuid'] as String?,
  orderUuid: json['order_uuid'] as String?,
  orderCode: json['order_code'] as String?,
  decisions: (json['decisions'] as List<dynamic>)
      .map((e) => CourierIssueDecision.fromJson(e as String))
      .toList(),
  resolvedAt: json['resolved_at'] as String?,
  decision: json['decision'] == null
      ? null
      : CourierIssueDecision.fromJson(json['decision'] as String),
  resolvedBy: json['resolved_by'] == null
      ? null
      : ResolvedBy2.fromJson(json['resolved_by'] as Map<String, dynamic>),
  note: json['note'] as String?,
);

Map<String, dynamic> _$Data53ToJson(Data53 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'type': instance.type,
  'reason': instance.reason,
  'created_at': instance.createdAt,
  'courier': instance.courier,
  'delivery_uuid': instance.deliveryUuid,
  'order_uuid': instance.orderUuid,
  'order_code': instance.orderCode,
  'decisions': instance.decisions,
  'resolved_at': instance.resolvedAt,
  'decision': instance.decision,
  'resolved_by': instance.resolvedBy,
  'note': instance.note,
};
