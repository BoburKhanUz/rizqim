// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'manual_receipts.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ManualReceipts _$ManualReceiptsFromJson(Map<String, dynamic> json) =>
    ManualReceipts(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$ManualReceiptsToJson(ManualReceipts instance) =>
    <String, dynamic>{'count': instance.count, 'amount': instance.amount};
