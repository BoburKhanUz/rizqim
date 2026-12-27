// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data28 _$Data28FromJson(Map<String, dynamic> json) => Data28(
  orderUuid: json['order_uuid'] as String,
  orderNumber: json['order_number'] as String?,
  status: json['status'] as String,
  paymentUrl: json['payment_url'],
  paymentExpiresAt: json['payment_expires_at'] as String?,
);

Map<String, dynamic> _$Data28ToJson(Data28 instance) => <String, dynamic>{
  'order_uuid': instance.orderUuid,
  'order_number': instance.orderNumber,
  'status': instance.status,
  'payment_url': instance.paymentUrl,
  'payment_expires_at': instance.paymentExpiresAt,
};
