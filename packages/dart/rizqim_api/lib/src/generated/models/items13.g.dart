// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items13.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items13 _$Items13FromJson(Map<String, dynamic> json) => Items13(
  quantityPerPerson: json['quantity_per_person'] as num,
  productId: (json['product_id'] as num?)?.toInt(),
  productVariantId: (json['product_variant_id'] as num?)?.toInt(),
  name: json['name'] as String?,
  unit: json['unit'] == null ? null : Unit2.fromJson(json['unit'] as String?),
);

Map<String, dynamic> _$Items13ToJson(Items13 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'product_variant_id': instance.productVariantId,
  'name': instance.name,
  'quantity_per_person': instance.quantityPerPerson,
  'unit': instance.unit,
};
