// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items21.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items21 _$Items21FromJson(Map<String, dynamic> json) => Items21(
  quantityPerPerson: json['quantity_per_person'] as num,
  productId: (json['product_id'] as num?)?.toInt(),
  productVariantId: (json['product_variant_id'] as num?)?.toInt(),
  name: json['name'] as String?,
  unit: json['unit'] == null ? null : Unit3.fromJson(json['unit'] as String?),
);

Map<String, dynamic> _$Items21ToJson(Items21 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'product_variant_id': instance.productVariantId,
  'name': instance.name,
  'quantity_per_person': instance.quantityPerPerson,
  'unit': instance.unit,
};
