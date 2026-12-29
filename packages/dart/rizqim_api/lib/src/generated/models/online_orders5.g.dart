// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'online_orders5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OnlineOrders5 _$OnlineOrders5FromJson(Map<String, dynamic> json) =>
    OnlineOrders5(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
    );

Map<String, dynamic> _$OnlineOrders5ToJson(OnlineOrders5 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
    };
