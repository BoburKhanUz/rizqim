// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines28.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines28 _$Lines28FromJson(Map<String, dynamic> json) => Lines28(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  name: json['name'] as String?,
  baseUnit: json['base_unit'] as String?,
  quantity: json['quantity'] as String,
);

Map<String, dynamic> _$Lines28ToJson(Lines28 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'quantity': instance.quantity,
};
