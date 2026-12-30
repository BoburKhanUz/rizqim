// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds18 _$Refunds18FromJson(Map<String, dynamic> json) => Refunds18(
  kind: RefundRoute.fromJson(json['kind'] as String),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Refunds18ToJson(Refunds18 instance) => <String, dynamic>{
  'kind': instance.kind,
  'amount': instance.amount,
};
