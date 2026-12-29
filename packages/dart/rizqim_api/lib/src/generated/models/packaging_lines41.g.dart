// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'packaging_lines41.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PackagingLines41 _$PackagingLines41FromJson(Map<String, dynamic> json) =>
    PackagingLines41(
      ruleId: (json['rule_id'] as num?)?.toInt(),
      name: json['name'] as String,
      quantity: (json['quantity'] as num).toInt(),
      unit: json['unit'] as String?,
      unitPrice: json['unit_price'] as String?,
      amount: json['amount'] as String,
      removed: json['removed'] as bool,
    );

Map<String, dynamic> _$PackagingLines41ToJson(PackagingLines41 instance) =>
    <String, dynamic>{
      'rule_id': instance.ruleId,
      'name': instance.name,
      'quantity': instance.quantity,
      'unit': instance.unit,
      'unit_price': instance.unitPrice,
      'amount': instance.amount,
      'removed': instance.removed,
    };
