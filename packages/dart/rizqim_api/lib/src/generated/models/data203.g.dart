// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data203.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data203 _$Data203FromJson(Map<String, dynamic> json) => Data203(
  branchId: (json['branch_id'] as num?)?.toInt(),
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$Data203ToJson(Data203 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'ingredients': instance.ingredients,
};
