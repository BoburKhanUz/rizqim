// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items10 _$Items10FromJson(Map<String, dynamic> json) => Items10(
  variantId: json['variant_id'] as String,
  quantity: json['quantity'] as num,
  modifiers: (json['modifiers'] as List<dynamic>?)
      ?.map((e) => e as String)
      .toList(),
  combo: (json['combo'] as List<dynamic>?)
      ?.map((e) => Combo2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Items10ToJson(Items10 instance) => <String, dynamic>{
  'variant_id': instance.variantId,
  'quantity': instance.quantity,
  'modifiers': instance.modifiers,
  'combo': instance.combo,
};
