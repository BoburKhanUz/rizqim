// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'products7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Products7 _$Products7FromJson(Map<String, dynamic> json) => Products7(
  productId: (json['product_id'] as num).toInt(),
  name: json['name'] as String,
  categoryId: (json['category_id'] as num).toInt(),
  targetSeconds: (json['target_seconds'] as num).toInt(),
);

Map<String, dynamic> _$Products7ToJson(Products7 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'name': instance.name,
  'category_id': instance.categoryId,
  'target_seconds': instance.targetSeconds,
};
