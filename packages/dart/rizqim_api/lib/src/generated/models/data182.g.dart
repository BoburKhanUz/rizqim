// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data182.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data182 _$Data182FromJson(Map<String, dynamic> json) => Data182(
  entryId: (json['entry_id'] as num).toInt(),
  branchId: (json['branch_id'] as num).toInt(),
  ingredientId: (json['ingredient_id'] as num).toInt(),
  reason: json['reason'] as String,
  until: json['until'] as String?,
  closedProductIds: (json['closed_product_ids'] as List<dynamic>)
      .map((e) => (e as num).toInt())
      .toList(),
);

Map<String, dynamic> _$Data182ToJson(Data182 instance) => <String, dynamic>{
  'entry_id': instance.entryId,
  'branch_id': instance.branchId,
  'ingredient_id': instance.ingredientId,
  'reason': instance.reason,
  'until': instance.until,
  'closed_product_ids': instance.closedProductIds,
};
