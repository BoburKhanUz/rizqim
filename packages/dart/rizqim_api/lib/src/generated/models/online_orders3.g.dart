// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'online_orders3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OnlineOrders3 _$OnlineOrders3FromJson(Map<String, dynamic> json) =>
    OnlineOrders3(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
    );

Map<String, dynamic> _$OnlineOrders3ToJson(OnlineOrders3 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
    };
