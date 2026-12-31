// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data15.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data15 _$Data15FromJson(Map<String, dynamic> json) => Data15(
  state: json['state'] as String,
  orderUuid: json['order_uuid'] as String?,
  orderNumber: json['order_number'] as String?,
  status: json['status'] as String?,
  paymentUrl: json['payment_url'] as String?,
  paymentExpiresAt: json['payment_expires_at'] as String?,
);

Map<String, dynamic> _$Data15ToJson(Data15 instance) => <String, dynamic>{
  'state': instance.state,
  'order_uuid': instance.orderUuid,
  'order_number': instance.orderNumber,
  'status': instance.status,
  'payment_url': instance.paymentUrl,
  'payment_expires_at': instance.paymentExpiresAt,
};
