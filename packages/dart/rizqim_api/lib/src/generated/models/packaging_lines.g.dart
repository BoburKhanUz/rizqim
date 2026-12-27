// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'packaging_lines.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PackagingLines _$PackagingLinesFromJson(Map<String, dynamic> json) =>
    PackagingLines(
      name: json['name'] as String,
      quantity: (json['quantity'] as num).toInt(),
      unit: json['unit'] as String?,
      unitPrice: json['unit_price'] as String,
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$PackagingLinesToJson(PackagingLines instance) =>
    <String, dynamic>{
      'name': instance.name,
      'quantity': instance.quantity,
      'unit': instance.unit,
      'unit_price': instance.unitPrice,
      'amount': instance.amount,
    };
