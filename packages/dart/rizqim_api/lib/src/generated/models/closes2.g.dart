// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'closes2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Closes2 _$Closes2FromJson(Map<String, dynamic> json) => Closes2(
  products: (json['products'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  variants: (json['variants'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Closes2ToJson(Closes2 instance) => <String, dynamic>{
  'products': instance.products,
  'variants': instance.variants,
};
