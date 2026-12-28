// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data261.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data261 _$Data261FromJson(Map<String, dynamic> json) => Data261(
  productId: (json['product_id'] as num).toInt(),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data261ToJson(Data261 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'prices': instance.prices,
};
