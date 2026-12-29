// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'closes.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Closes _$ClosesFromJson(Map<String, dynamic> json) => Closes(
  products: (json['products'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
  variants: (json['variants'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$ClosesToJson(Closes instance) => <String, dynamic>{
  'products': instance.products,
  'variants': instance.variants,
};
