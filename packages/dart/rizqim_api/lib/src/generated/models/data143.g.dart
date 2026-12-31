// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data143.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data143 _$Data143FromJson(Map<String, dynamic> json) => Data143(
  ingredient: Ingredient2.fromJson(json['ingredient'] as Map<String, dynamic>),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data143ToJson(Data143 instance) => <String, dynamic>{
  'ingredient': instance.ingredient,
  'prices': instance.prices,
};
