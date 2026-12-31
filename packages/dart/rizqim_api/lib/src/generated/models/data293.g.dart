// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data293.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data293 _$Data293FromJson(Map<String, dynamic> json) => Data293(
  productId: (json['product_id'] as num).toInt(),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data293ToJson(Data293 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'prices': instance.prices,
};
