// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data210.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data210 _$Data210FromJson(Map<String, dynamic> json) => Data210(
  productId: (json['product_id'] as num).toInt(),
  channels: json['channels'] as List<dynamic>,
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices5.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data210ToJson(Data210 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'channels': instance.channels,
  'prices': instance.prices,
};
