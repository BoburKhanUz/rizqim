// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data184.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data184 _$Data184FromJson(Map<String, dynamic> json) => Data184(
  branchId: (json['branch_id'] as num?)?.toInt(),
  ingredients: (json['ingredients'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
);

Map<String, dynamic> _$Data184ToJson(Data184 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'ingredients': instance.ingredients,
};
