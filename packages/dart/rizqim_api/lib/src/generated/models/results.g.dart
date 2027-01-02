// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'results.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Results _$ResultsFromJson(Map<String, dynamic> json) => Results(
  opId: json['op_id'] as String,
  status: CourierSyncStatus.fromJson(json['status'] as String),
  reason: json['reason'] == null
      ? null
      : CourierSyncRejectReason.fromJson(json['reason'] as String),
  data: json['data'] == null
      ? null
      : Data44.fromJson(json['data'] as Map<String, dynamic>),
  delivery: json['delivery'] == null
      ? null
      : Delivery.fromJson(json['delivery'] as Map<String, dynamic>),
);

Map<String, dynamic> _$ResultsToJson(Results instance) => <String, dynamic>{
  'op_id': instance.opId,
  'status': instance.status,
  'reason': instance.reason,
  'data': instance.data,
  'delivery': instance.delivery,
};
