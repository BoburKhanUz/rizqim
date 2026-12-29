// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'online_orders2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OnlineOrders2 _$OnlineOrders2FromJson(Map<String, dynamic> json) =>
    OnlineOrders2(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
      cash: json['cash'] as String,
    );

Map<String, dynamic> _$OnlineOrders2ToJson(OnlineOrders2 instance) =>
    <String, dynamic>{
      'count': instance.count,
      'amount': instance.amount,
      'cash': instance.cash,
    };
