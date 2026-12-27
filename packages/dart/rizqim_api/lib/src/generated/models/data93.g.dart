// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data93.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data93 _$Data93FromJson(Map<String, dynamic> json) => Data93(
  branchId: (json['branch_id'] as num).toInt(),
  productIds: json['product_ids'] as List<dynamic>,
);

Map<String, dynamic> _$Data93ToJson(Data93 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'product_ids': instance.productIds,
};
