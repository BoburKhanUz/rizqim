// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'items101.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Items101 _$Items101FromJson(Map<String, dynamic> json) => Items101(
  id: (json['id'] as num).toInt(),
  productName: json['product_name'] as String,
  variantName: json['variant_name'] as String?,
  quantity: json['quantity'] as num,
  unit: MenuUnit.fromJson(json['unit'] as String),
  unitPrice: json['unit_price'] as String,
  modifiers: (json['modifiers'] as List<dynamic>)
      .map((e) => Modifiers52.fromJson(e as Map<String, dynamic>))
      .toList(),
  modifiersTotal: json['modifiers_total'] as String,
  totalPrice: json['total_price'] as String,
  comboParts: (json['combo_parts'] as List<dynamic>?)
      ?.map((e) => ComboParts12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Items101ToJson(Items101 instance) => <String, dynamic>{
  'id': instance.id,
  'product_name': instance.productName,
  'variant_name': instance.variantName,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'unit_price': instance.unitPrice,
  'modifiers': instance.modifiers,
  'modifiers_total': instance.modifiersTotal,
  'total_price': instance.totalPrice,
  'combo_parts': instance.comboParts,
};
