// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payment7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payment7 _$Payment7FromJson(Map<String, dynamic> json) => Payment7(
  uuid: json['uuid'] as String,
  tender: json['tender'] as String,
  amount: json['amount'] as String,
  status: json['status'] as String,
  allocated: json['allocated'] as bool,
  billUuid: json['bill_uuid'] as String?,
  shiftUuid: json['shift_uuid'] as String?,
  lateSync: json['late_sync'] as bool,
  remainder: json['remainder'] as bool,
  orderUuid: json['order_uuid'] as String?,
  orderStatus: json['order_status'] as String?,
  orderClosed: json['order_closed'] as bool,
);

Map<String, dynamic> _$Payment7ToJson(Payment7 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'tender': instance.tender,
  'amount': instance.amount,
  'status': instance.status,
  'allocated': instance.allocated,
  'bill_uuid': instance.billUuid,
  'shift_uuid': instance.shiftUuid,
  'late_sync': instance.lateSync,
  'remainder': instance.remainder,
  'order_uuid': instance.orderUuid,
  'order_status': instance.orderStatus,
  'order_closed': instance.orderClosed,
};
