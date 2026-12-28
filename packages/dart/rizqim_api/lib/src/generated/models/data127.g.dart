// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data127.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data127 _$Data127FromJson(Map<String, dynamic> json) => Data127(
  ingredient: Ingredient2.fromJson(json['ingredient'] as Map<String, dynamic>),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data127ToJson(Data127 instance) => <String, dynamic>{
  'ingredient': instance.ingredient,
  'prices': instance.prices,
};
