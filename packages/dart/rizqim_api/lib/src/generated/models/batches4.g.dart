// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'batches4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Batches4 _$Batches4FromJson(Map<String, dynamic> json) => Batches4(
  productId: (json['product_id'] as num).toInt(),
  productVariantId: (json['product_variant_id'] as num?)?.toInt(),
  productName: json['product_name'] as String,
  variantName: json['variant_name'] as String?,
  batches: (json['batches'] as num).toInt(),
);

Map<String, dynamic> _$Batches4ToJson(Batches4 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'product_variant_id': instance.productVariantId,
  'product_name': instance.productName,
  'variant_name': instance.variantName,
  'batches': instance.batches,
};
