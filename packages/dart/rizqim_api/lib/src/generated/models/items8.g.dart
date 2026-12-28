// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items8 _$Items8FromJson(Map<String, dynamic> json) => Items8(
  productId: (json['product_id'] as num).toInt(),
  targetSeconds: (json['target_seconds'] as num?)?.toInt(),
);

Map<String, dynamic> _$Items8ToJson(Items8 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'target_seconds': instance.targetSeconds,
};
