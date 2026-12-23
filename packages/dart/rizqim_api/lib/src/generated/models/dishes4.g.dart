// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dishes4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Dishes4 _$Dishes4FromJson(Map<String, dynamic> json) => Dishes4(
  productVariantId: (json['product_variant_id'] as num).toInt(),
  productName: json['product_name'] as String,
  variantName: json['variant_name'] as String?,
  quantity: json['quantity'] as String,
  lines: (json['lines'] as num).toInt(),
  lastSoldAt: json['last_sold_at'] as String?,
  revenue: json['revenue'] as String?,
);

Map<String, dynamic> _$Dishes4ToJson(Dishes4 instance) => <String, dynamic>{
  'product_variant_id': instance.productVariantId,
  'product_name': instance.productName,
  'variant_name': instance.variantName,
  'quantity': instance.quantity,
  'lines': instance.lines,
  'last_sold_at': instance.lastSoldAt,
  'revenue': instance.revenue,
};
