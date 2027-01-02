// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data33.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data33 _$Data33FromJson(Map<String, dynamic> json) => Data33(
  state: json['state'] as String,
  orderUuid: json['order_uuid'] as String?,
  orderNumber: json['order_number'] as String?,
  status: json['status'] as String?,
  paymentUrl: json['payment_url'] as String?,
  paymentExpiresAt: json['payment_expires_at'] as String?,
);

Map<String, dynamic> _$Data33ToJson(Data33 instance) => <String, dynamic>{
  'state': instance.state,
  'order_uuid': instance.orderUuid,
  'order_number': instance.orderNumber,
  'status': instance.status,
  'payment_url': instance.paymentUrl,
  'payment_expires_at': instance.paymentExpiresAt,
};
