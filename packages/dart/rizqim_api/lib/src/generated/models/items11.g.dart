// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items11.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items11 _$Items11FromJson(Map<String, dynamic> json) => Items11(
  productId: (json['product_id'] as num).toInt(),
  targetSeconds: (json['target_seconds'] as num?)?.toInt(),
);

Map<String, dynamic> _$Items11ToJson(Items11 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'target_seconds': instance.targetSeconds,
};
