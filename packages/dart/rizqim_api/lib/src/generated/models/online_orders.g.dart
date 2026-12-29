// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'online_orders.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OnlineOrders _$OnlineOrdersFromJson(Map<String, dynamic> json) => OnlineOrders(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  cash: json['cash'] as String,
);

Map<String, dynamic> _$OnlineOrdersToJson(OnlineOrders instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
    };
