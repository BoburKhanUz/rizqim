// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data73.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data73 _$Data73FromJson(Map<String, dynamic> json) => Data73(
  orderUuid: json['order_uuid'] as String,
  orderNumber: json['order_number'] as String?,
  status: json['status'] as String,
  paymentUrl: json['payment_url'] as String?,
  paymentExpiresAt: json['payment_expires_at'] as String?,
);

Map<String, dynamic> _$Data73ToJson(Data73 instance) => <String, dynamic>{
  'order_uuid': instance.orderUuid,
  'order_number': instance.orderNumber,
  'status': instance.status,
  'payment_url': instance.paymentUrl,
  'payment_expires_at': instance.paymentExpiresAt,
};
