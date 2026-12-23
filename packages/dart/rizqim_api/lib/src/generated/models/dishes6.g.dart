// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dishes6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Dishes6 _$Dishes6FromJson(Map<String, dynamic> json) => Dishes6(
  productId: (json['product_id'] as num?)?.toInt(),
  name: json['name'] as String,
  unit: json['unit'] as String,
  quantityPerPerson: json['quantity_per_person'] as String?,
  quantity: json['quantity'] as String,
  kg: json['kg'] as String?,
);

Map<String, dynamic> _$Dishes6ToJson(Dishes6 instance) => <String, dynamic>{
  'product_id': instance.productId,
  'name': instance.name,
  'unit': instance.unit,
  'quantity_per_person': instance.quantityPerPerson,
  'quantity': instance.quantity,
  'kg': instance.kg,
};
