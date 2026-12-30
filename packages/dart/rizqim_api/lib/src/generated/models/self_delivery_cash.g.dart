// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'self_delivery_cash.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

SelfDeliveryCash _$SelfDeliveryCashFromJson(Map<String, dynamic> json) =>
    SelfDeliveryCash(
      userId: (json['user_id'] as num).toInt(),
      name: json['name'] as String?,
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$SelfDeliveryCashToJson(SelfDeliveryCash instance) =>
    <String, dynamic>{
      'user_id': instance.userId,
      'name': instance.name,
      'count': instance.count,
      'amount': instance.amount,
    };
