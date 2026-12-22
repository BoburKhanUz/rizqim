// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data194.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data194 _$Data194FromJson(Map<String, dynamic> json) => Data194(
  productId: (json['product_id'] as num).toInt(),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data194ToJson(Data194 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'prices': instance.prices,
};
