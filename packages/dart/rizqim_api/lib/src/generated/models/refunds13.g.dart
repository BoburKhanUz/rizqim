// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Refunds13 _$Refunds13FromJson(Map<String, dynamic> json) => Refunds13(
  kind: RefundRoute.fromJson(json['kind'] as String),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$Refunds13ToJson(Refunds13 instance) => <String, dynamic>{
  'kind': instance.kind,
  'amount': instance.amount,
};
