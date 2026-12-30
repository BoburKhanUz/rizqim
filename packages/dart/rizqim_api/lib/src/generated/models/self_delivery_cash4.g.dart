// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'self_delivery_cash4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SelfDeliveryCash4 _$SelfDeliveryCash4FromJson(Map<String, dynamic> json) =>
    SelfDeliveryCash4(
      userId: (json['user_id'] as num).toInt(),
      name: json['name'] as String?,
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$SelfDeliveryCash4ToJson(SelfDeliveryCash4 instance) =>
    <String, dynamic>{
      'user_id': instance.userId,
      'name': instance.name,
      'count': instance.count,
      'amount': instance.amount,
    };
