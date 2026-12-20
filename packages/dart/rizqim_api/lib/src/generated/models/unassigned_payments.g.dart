// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'unassigned_payments.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

UnassignedPayments _$UnassignedPaymentsFromJson(Map<String, dynamic> json) =>
    UnassignedPayments(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$UnassignedPaymentsToJson(UnassignedPayments instance) =>
    <String, dynamic>{'count': instance.count, 'amount': instance.amount};
