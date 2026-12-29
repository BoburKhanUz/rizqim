// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'packaging_lines40.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PackagingLines40 _$PackagingLines40FromJson(Map<String, dynamic> json) =>
    PackagingLines40(
      ruleId: (json['rule_id'] as num).toInt(),
      name: json['name'] as String,
      quantity: (json['quantity'] as num).toInt(),
      unit: json['unit'] as String,
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$PackagingLines40ToJson(PackagingLines40 instance) =>
    <String, dynamic>{
      'rule_id': instance.ruleId,
      'name': instance.name,
      'quantity': instance.quantity,
      'unit': instance.unit,
      'amount': instance.amount,
    };
