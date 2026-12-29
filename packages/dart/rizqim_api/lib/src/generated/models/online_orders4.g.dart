// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'online_orders4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OnlineOrders4 _$OnlineOrders4FromJson(Map<String, dynamic> json) =>
    OnlineOrders4(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
    );

Map<String, dynamic> _$OnlineOrders4ToJson(OnlineOrders4 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
    };
