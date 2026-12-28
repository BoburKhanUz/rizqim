// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'due_orders.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DueOrders _$DueOrdersFromJson(Map<String, dynamic> json) => DueOrders(
  orderCode: json['order_code'] as String,
  deliveryUuid: json['delivery_uuid'] as String,
  due: json['due'] as String,
);

Map<String, dynamic> _$DueOrdersToJson(DueOrders instance) => <String, dynamic>{
  'order_code': instance.orderCode,
  'delivery_uuid': instance.deliveryUuid,
  'due': instance.due,
};
