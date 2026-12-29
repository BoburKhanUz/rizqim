// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'due_orders2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DueOrders2 _$DueOrders2FromJson(Map<String, dynamic> json) => DueOrders2(
  orderCode: json['order_code'] as String,
  deliveryUuid: json['delivery_uuid'] as String,
  due: json['due'] as String,
);

Map<String, dynamic> _$DueOrders2ToJson(DueOrders2 instance) =>
    <String, dynamic>{
      'order_code': instance.orderCode,
      'delivery_uuid': instance.deliveryUuid,
      'due': instance.due,
    };
