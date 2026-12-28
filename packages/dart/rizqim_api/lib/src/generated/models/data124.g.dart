// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data124.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data124 _$Data124FromJson(Map<String, dynamic> json) => Data124(
  ingredient: Ingredient2.fromJson(json['ingredient'] as Map<String, dynamic>),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data124ToJson(Data124 instance) => <String, dynamic>{
  'ingredient': instance.ingredient,
  'prices': instance.prices,
};
