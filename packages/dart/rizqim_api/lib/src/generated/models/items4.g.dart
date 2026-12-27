// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items4 _$Items4FromJson(Map<String, dynamic> json) => Items4(
  productId: (json['product_id'] as num).toInt(),
  targetSeconds: (json['target_seconds'] as num?)?.toInt(),
);

Map<String, dynamic> _$Items4ToJson(Items4 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'target_seconds': instance.targetSeconds,
};
