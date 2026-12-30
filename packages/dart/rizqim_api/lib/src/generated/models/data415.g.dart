// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data415.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data415 _$Data415FromJson(Map<String, dynamic> json) => Data415(
  courier: Courier9.fromJson(json['courier'] as Map<String, dynamic>),
  balance: json['balance'] as String,
  held: json['held'] as String,
  limit: json['limit'] as String,
  limitOwn: json['limit_own'] as bool,
  maxReceivable: json['max_receivable'] as String,
  maxPayout: json['max_payout'] as String,
  dueOrders: (json['due_orders'] as List<dynamic>)
      .map((e) => DueOrders2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data415ToJson(Data415 instance) => <String, dynamic>{
  'courier': instance.courier,
  'balance': instance.balance,
  'held': instance.held,
  'limit': instance.limit,
  'limit_own': instance.limitOwn,
  'max_receivable': instance.maxReceivable,
  'max_payout': instance.maxPayout,
  'due_orders': instance.dueOrders,
};
