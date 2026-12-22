// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines5 _$Lines5FromJson(Map<String, dynamic> json) => Lines5(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  quantity: json['quantity'] as num,
  unit: RecipeUnit.fromJson(json['unit'] as String),
  lossPercent: json['loss_percent'] as num?,
);

Map<String, dynamic> _$Lines5ToJson(Lines5 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'quantity': instance.quantity,
  'unit': instance.unit,
  'loss_percent': instance.lossPercent,
};
