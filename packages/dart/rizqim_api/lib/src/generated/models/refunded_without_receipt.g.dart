// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunded_without_receipt.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

RefundedWithoutReceipt _$RefundedWithoutReceiptFromJson(
  Map<String, dynamic> json,
) => RefundedWithoutReceipt(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$RefundedWithoutReceiptToJson(
  RefundedWithoutReceipt instance,
) => <String, dynamic>{'count': instance.count, 'amount': instance.amount};
