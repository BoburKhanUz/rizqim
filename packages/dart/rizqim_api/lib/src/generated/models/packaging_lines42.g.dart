// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'packaging_lines42.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PackagingLines42 _$PackagingLines42FromJson(Map<String, dynamic> json) =>
    PackagingLines42(
      ruleId: (json['rule_id'] as num?)?.toInt(),
      name: json['name'] as String,
      quantity: (json['quantity'] as num).toInt(),
      unit: json['unit'] as String?,
      unitPrice: json['unit_price'] as String?,
      amount: json['amount'] as String,
      removed: json['removed'] as bool,
    );

Map<String, dynamic> _$PackagingLines42ToJson(PackagingLines42 instance) =>
    <String, dynamic>{
      'rule_id': instance.ruleId,
      'name': instance.name,
      'quantity': instance.quantity,
      'unit': instance.unit,
      'unit_price': instance.unitPrice,
      'amount': instance.amount,
      'removed': instance.removed,
    };
