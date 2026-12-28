// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data263.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data263 _$Data263FromJson(Map<String, dynamic> json) => Data263(
  productId: (json['product_id'] as num).toInt(),
  channels: json['channels'] as List<dynamic>,
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data263ToJson(Data263 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'channels': instance.channels,
  'prices': instance.prices,
};
