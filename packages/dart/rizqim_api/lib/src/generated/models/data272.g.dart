// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data272.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data272 _$Data272FromJson(Map<String, dynamic> json) => Data272(
  branchId: (json['branch_id'] as num).toInt(),
  seesMoney: json['sees_money'] as bool,
  from: json['from'] as String,
  to: json['to'] as String,
  storeHasRecipes: json['store_has_recipes'] as bool,
  dishes: (json['dishes'] as List<dynamic>)
      .map((e) => Dishes4.fromJson(e as Map<String, dynamic>))
      .toList(),
  batches: (json['batches'] as List<dynamic>)
      .map((e) => Batches4.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data272ToJson(Data272 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'sees_money': instance.seesMoney,
  'from': instance.from,
  'to': instance.to,
  'store_has_recipes': instance.storeHasRecipes,
  'dishes': instance.dishes,
  'batches': instance.batches,
};
