// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data320.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data320 _$Data320FromJson(Map<String, dynamic> json) => Data320(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  from: json['from'] as String,
  to: json['to'] as String,
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => Ingredients6.fromJson(e as Map<String, dynamic>))
      .toList(),
  dishes: (json['dishes'] as List<dynamic>)
      .map((e) => Dishes5.fromJson(e as Map<String, dynamic>))
      .toList(),
  ingredientsAmount: json['ingredients_amount'] as String?,
  ingredientsAmountPartial: json['ingredients_amount_partial'] as bool?,
  dishesAmount: json['dishes_amount'] as String?,
  dishesAmountPartial: json['dishes_amount_partial'] as bool?,
  unsoldAmount: json['unsold_amount'] as String?,
  unsoldAmountPartial: json['unsold_amount_partial'] as bool?,
);

Map<String, dynamic> _$Data320ToJson(Data320 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'from': instance.from,
  'to': instance.to,
  'ingredients': instance.ingredients,
  'dishes': instance.dishes,
  'ingredients_amount': instance.ingredientsAmount,
  'ingredients_amount_partial': instance.ingredientsAmountPartial,
  'dishes_amount': instance.dishesAmount,
  'dishes_amount_partial': instance.dishesAmountPartial,
  'unsold_amount': instance.unsoldAmount,
  'unsold_amount_partial': instance.unsoldAmountPartial,
};
