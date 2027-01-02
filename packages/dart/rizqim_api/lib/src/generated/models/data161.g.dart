// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data161.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data161 _$Data161FromJson(Map<String, dynamic> json) => Data161(
  ingredient: Ingredient2.fromJson(json['ingredient'] as Map<String, dynamic>),
  prices: (json['prices'] as List<dynamic>)
      .map((e) => Prices2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data161ToJson(Data161 instance) => <String, dynamic>{
  'ingredient': instance.ingredient,
  'prices': instance.prices,
};
