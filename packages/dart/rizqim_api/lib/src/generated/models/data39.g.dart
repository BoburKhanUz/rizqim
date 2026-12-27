// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data39.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data39 _$Data39FromJson(Map<String, dynamic> json) => Data39(
  orderUuid: json['order_uuid'] as String,
  orderNumber: json['order_number'] as String?,
  status: json['status'] as String,
  paymentUrl: json['payment_url'],
  paymentExpiresAt: json['payment_expires_at'] as String?,
);

Map<String, dynamic> _$Data39ToJson(Data39 instance) => <String, dynamic>{
  'order_uuid': instance.orderUuid,
  'order_number': instance.orderNumber,
  'status': instance.status,
  'payment_url': instance.paymentUrl,
  'payment_expires_at': instance.paymentExpiresAt,
};
