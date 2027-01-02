// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data149.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data149 _$Data149FromJson(Map<String, dynamic> json) => Data149(
  productId: (json['product_id'] as num).toInt(),
  productName: json['product_name'] as String,
  inCalculator: json['in_calculator'] as bool,
  personsPerKg: json['persons_per_kg'] as String,
  yieldQuantity: json['yield_quantity'] as String?,
  yieldUnit: json['yield_unit'] as String,
  yieldMissing: json['yield_missing'] as bool,
  portionGrams: (json['portion_grams'] as num?)?.toInt(),
  currentVersion: (json['current_version'] as num).toInt(),
  lines: (json['lines'] as List<dynamic>)
      .map((e) => Lines2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data149ToJson(Data149 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'product_name': instance.productName,
  'in_calculator': instance.inCalculator,
  'persons_per_kg': instance.personsPerKg,
  'yield_quantity': instance.yieldQuantity,
  'yield_unit': instance.yieldUnit,
  'yield_missing': instance.yieldMissing,
  'portion_grams': instance.portionGrams,
  'current_version': instance.currentVersion,
  'lines': instance.lines,
};
