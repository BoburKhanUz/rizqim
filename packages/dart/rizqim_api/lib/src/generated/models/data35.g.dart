// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data35.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data35 _$Data35FromJson(Map<String, dynamic> json) => Data35(
  courier: Courier2.fromJson(json['courier'] as Map<String, dynamic>),
  balance: json['balance'] as String,
  held: json['held'] as String,
  limit: json['limit'] as String,
  limitOwn: json['limit_own'] as bool,
  maxReceivable: json['max_receivable'] as String,
  maxPayout: json['max_payout'] as String,
  dueOrders: (json['due_orders'] as List<dynamic>)
      .map((e) => DueOrders.fromJson(e as Map<String, dynamic>))
      .toList(),
  lastReceivedAt: json['last_received_at'] as String?,
);

Map<String, dynamic> _$Data35ToJson(Data35 instance) => <String, dynamic>{
  'courier': instance.courier,
  'balance': instance.balance,
  'held': instance.held,
  'limit': instance.limit,
  'limit_own': instance.limitOwn,
  'max_receivable': instance.maxReceivable,
  'max_payout': instance.maxPayout,
  'due_orders': instance.dueOrders,
  'last_received_at': instance.lastReceivedAt,
};
