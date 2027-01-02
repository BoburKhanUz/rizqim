// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data105.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data105 _$Data105FromJson(Map<String, dynamic> json) => Data105(
  orderUuid: json['order_uuid'] as String,
  orderNumber: json['order_number'] as String?,
  status: json['status'] as String,
  paymentUrl: json['payment_url'] as String?,
  paymentExpiresAt: json['payment_expires_at'] as String?,
);

Map<String, dynamic> _$Data105ToJson(Data105 instance) => <String, dynamic>{
  'order_uuid': instance.orderUuid,
  'order_number': instance.orderNumber,
  'status': instance.status,
  'payment_url': instance.paymentUrl,
  'payment_expires_at': instance.paymentExpiresAt,
};
