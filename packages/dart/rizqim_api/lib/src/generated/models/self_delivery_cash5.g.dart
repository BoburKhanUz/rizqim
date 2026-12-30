// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'self_delivery_cash5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SelfDeliveryCash5 _$SelfDeliveryCash5FromJson(Map<String, dynamic> json) =>
    SelfDeliveryCash5(
      userId: (json['user_id'] as num).toInt(),
      name: json['name'] as String?,
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$SelfDeliveryCash5ToJson(SelfDeliveryCash5 instance) =>
    <String, dynamic>{
      'user_id': instance.userId,
      'name': instance.name,
      'count': instance.count,
      'amount': instance.amount,
    };
