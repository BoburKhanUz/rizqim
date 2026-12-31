// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data292.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data292 _$Data292FromJson(Map<String, dynamic> json) => Data292(
  productId: (json['product_id'] as num).toInt(),
  channels: json['channels'] as List<dynamic>,
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices6.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data292ToJson(Data292 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'channels': instance.channels,
  'prices': instance.prices,
};
