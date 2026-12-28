// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data264.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data264 _$Data264FromJson(Map<String, dynamic> json) => Data264(
  productId: (json['product_id'] as num).toInt(),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data264ToJson(Data264 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'prices': instance.prices,
};
