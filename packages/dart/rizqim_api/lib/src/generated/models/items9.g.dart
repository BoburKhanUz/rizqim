// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items9 _$Items9FromJson(Map<String, dynamic> json) => Items9(
  variantId: json['variant_id'] as String,
  quantity: json['quantity'] as num,
  modifiers: (json['modifiers'] as List<dynamic>?)
      ?.map((e) => e as String)
      .toList(),
  combo: (json['combo'] as List<dynamic>?)
      ?.map((e) => Combo.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Items9ToJson(Items9 instance) => <String, dynamic>{
  'variant_id': instance.variantId,
  'quantity': instance.quantity,
  'modifiers': instance.modifiers,
  'combo': instance.combo,
};
