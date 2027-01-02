// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'results2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Results2 _$Results2FromJson(Map<String, dynamic> json) => Results2(
  opId: json['op_id'] as String,
  status: CourierSyncStatus.fromJson(json['status'] as String),
  reason: json['reason'] == null
      ? null
      : CourierSyncRejectReason.fromJson(json['reason'] as String),
  data: json['data'] == null
      ? null
      : Data86.fromJson(json['data'] as Map<String, dynamic>),
  delivery: json['delivery'] == null
      ? null
      : Delivery2.fromJson(json['delivery'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Results2ToJson(Results2 instance) => <String, dynamic>{
  'op_id': instance.opId,
  'status': instance.status,
  'reason': instance.reason,
  'data': instance.data,
  'delivery': instance.delivery,
};
