// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data266.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data266 _$Data266FromJson(Map<String, dynamic> json) => Data266(
  productId: (json['product_id'] as num).toInt(),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data266ToJson(Data266 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'prices': instance.prices,
};
