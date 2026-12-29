// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payments.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payments _$PaymentsFromJson(Map<String, dynamic> json) => Payments(
  paidAt: json['paid_at'] as String,
  paidBy: json['paid_by'] as String?,
  amount: json['amount'] as String,
  deliveries: (json['deliveries'] as num).toInt(),
  from: json['from'] as String,
  to: json['to'] as String,
);

Map<String, dynamic> _$PaymentsToJson(Payments instance) => <String, dynamic>{
  'paid_at': instance.paidAt,
  'paid_by': instance.paidBy,
  'amount': instance.amount,
  'deliveries': instance.deliveries,
  'from': instance.from,
  'to': instance.to,
};
