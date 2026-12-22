// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines6 _$Lines6FromJson(Map<String, dynamic> json) => Lines6(
  name: json['name'] as String,
  baseUnit: json['base_unit'] as String?,
  kind: json['kind'] as String?,
  archived: json['archived'] as bool,
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as String,
  unit: json['unit'] as String,
  lossPercent: json['loss_percent'] as String,
  grossQuantity: json['gross_quantity'] as String?,
  unitPrice: json['unit_price'] as String?,
  cost: json['cost'] as String?,
  priceMissing: json['price_missing'] as bool,
);

Map<String, dynamic> _$Lines6ToJson(Lines6 instance) => <String, dynamic>{
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'kind': instance.kind,
  'archived': instance.archived,
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'loss_percent': instance.lossPercent,
  'gross_quantity': instance.grossQuantity,
  'unit_price': instance.unitPrice,
  'cost': instance.cost,
  'price_missing': instance.priceMissing,
};
