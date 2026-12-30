// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'self_delivery_cash2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SelfDeliveryCash2 _$SelfDeliveryCash2FromJson(Map<String, dynamic> json) =>
    SelfDeliveryCash2(
      userId: (json['user_id'] as num).toInt(),
      name: json['name'] as String?,
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$SelfDeliveryCash2ToJson(SelfDeliveryCash2 instance) =>
    <String, dynamic>{
      'user_id': instance.userId,
      'name': instance.name,
      'count': instance.count,
      'amount': instance.amount,
    };
