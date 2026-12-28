// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds12.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds12 _$Refunds12FromJson(Map<String, dynamic> json) => Refunds12(
  kind: RefundRoute.fromJson(json['kind'] as String),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Refunds12ToJson(Refunds12 instance) => <String, dynamic>{
  'kind': instance.kind,
  'amount': instance.amount,
};
