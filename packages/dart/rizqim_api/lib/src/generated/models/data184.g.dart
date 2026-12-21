// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data184.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data184 _$Data184FromJson(Map<String, dynamic> json) => Data184(
  productId: (json['product_id'] as num).toInt(),
  channels: json['channels'] as List<dynamic>,
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data184ToJson(Data184 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'channels': instance.channels,
  'prices': instance.prices,
};
