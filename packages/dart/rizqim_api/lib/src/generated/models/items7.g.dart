// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items7 _$Items7FromJson(Map<String, dynamic> json) => Items7(
  variantId: json['variant_id'] as String,
  quantity: json['quantity'] as num,
  modifiers: (json['modifiers'] as List<dynamic>?)
      ?.map((e) => e as String)
      .toList(),
  combo: (json['combo'] as List<dynamic>?)
      ?.map((e) => Combo2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Items7ToJson(Items7 instance) => <String, dynamic>{
  'variant_id': instance.variantId,
  'quantity': instance.quantity,
  'modifiers': instance.modifiers,
  'combo': instance.combo,
};
