// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'prices5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Prices5 _$Prices5FromJson(Map<String, dynamic> json) => Prices5(
  variantId: (json['variant_id'] as num).toInt(),
  price: json['price'] as num,
  was: (json['was'] as num).toInt(),
);

Map<String, dynamic> _$Prices5ToJson(Prices5 instance) => <String, dynamic>{
  'variant_id': instance.variantId,
  'price': instance.price,
  'was': instance.was,
};
