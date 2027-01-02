// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data311.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data311 _$Data311FromJson(Map<String, dynamic> json) => Data311(
  productId: (json['product_id'] as num).toInt(),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices7.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data311ToJson(Data311 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'prices': instance.prices,
};
