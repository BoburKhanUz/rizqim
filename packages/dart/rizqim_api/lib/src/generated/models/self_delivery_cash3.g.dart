// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'self_delivery_cash3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SelfDeliveryCash3 _$SelfDeliveryCash3FromJson(Map<String, dynamic> json) =>
    SelfDeliveryCash3(
      userId: (json['user_id'] as num).toInt(),
      name: json['name'] as String?,
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$SelfDeliveryCash3ToJson(SelfDeliveryCash3 instance) =>
    <String, dynamic>{
      'user_id': instance.userId,
      'name': instance.name,
      'count': instance.count,
      'amount': instance.amount,
    };
