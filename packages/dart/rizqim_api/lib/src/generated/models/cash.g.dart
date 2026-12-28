// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'cash.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Cash _$CashFromJson(Map<String, dynamic> json) => Cash(
  balance: json['balance'] as String,
  held: json['held'] as String,
  limit: json['limit'] as String,
);

Map<String, dynamic> _$CashToJson(Cash instance) => <String, dynamic>{
  'balance': instance.balance,
  'held': instance.held,
  'limit': instance.limit,
};
